<?php

declare(strict_types=1);

namespace App\Modules\Services\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Customers\Contracts\CustomerRecipient;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/** Lo común a las solicitudes del cliente: abrir una sola por servicio, cambiar de estado con auditoría y avisar al personal. */
final class ServiceRequestStore
{
    /** Transiciones admitidas (docs/03, solicitudes de servicio). */
    private const TRANSITIONS = [
        'requested' => ['scheduled', 'completed', 'rejected', 'cancelled'],
        'pending_payment' => ['applying', 'cancelled'],
        'scheduled' => ['applying', 'completed', 'cancelled', 'needs_attention'],
        'applying' => ['completed', 'needs_attention', 'cancelled'],
        'needs_attention' => ['applying', 'completed', 'rejected', 'cancelled'],
        'completed' => [], 'rejected' => [], 'cancelled' => [],
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TaskService $tasks,
        private readonly UserNotifier $notifier,
        private readonly NotificationService $mail,
        private readonly CustomerRecipient $recipients,
    ) {}

    public function open(string $serviceId): ?ServiceRequest
    {
        return ServiceRequest::query()->where('service_id', $serviceId)->whereIn('status', ServiceRequest::OPEN)->first();
    }

    /** @param array<string, mixed> $data */
    public function create(Service $service, array $data): ServiceRequest
    {
        $request = new ServiceRequest;
        $request->forceFill(['service_id' => $service->id, 'customer_id' => $service->customer_id, 'requested_by' => auth()->id()] + $data)->save();
        $this->audit->record('service_request.created', 'service_request', (string) $request->id, null, $request->refresh()->attributesToArray(), [], $service->customer_id);

        return $request;
    }

    /** @param array<string, mixed> $data */
    public function move(ServiceRequest $request, string $to, array $data = []): ServiceRequest
    {
        return DB::transaction(function () use ($request, $to, $data): ServiceRequest {
            $request = ServiceRequest::query()->lockForUpdate()->findOrFail($request->id);
            if (! in_array($to, self::TRANSITIONS[$request->status], true)) {
                throw new ProblemException(409, 'invalid_transition', 'La solicitud ya cambió. Actualice la página.', ['status' => $request->status]);
            }
            $before = $request->attributesToArray();
            $request->forceFill(['status' => $to] + ($to === 'completed' ? ['completed_at' => now(), 'last_error' => null] : []) + $data)->save();
            $this->audit->record('service_request.'.$to, 'service_request', (string) $request->id, $before, $request->refresh()->attributesToArray(), [], $request->customer_id);
            DB::afterCommit(fn () => rescue(fn () => $this->tellCustomer($request)));

            return $request;
        });
    }

    /** Correo al cliente con el resultado. La cancelación inmediata ya la avisa `service.cancelled`. */
    private function tellCustomer(ServiceRequest $request): void
    {
        $template = match (true) {
            $request->type === 'plan_change' && $request->status === 'completed' => 'service.plan_changed',
            $request->type === 'cancellation' && $request->status === 'scheduled' => 'service.cancellation_scheduled',
            $request->status === 'rejected' => 'service.request_rejected',
            default => null,
        };
        $to = $template === null ? null : $this->recipients->resolve((string) $request->customer_id);
        $service = $to === null ? null : Service::query()->find($request->service_id);
        if ($to === null || $service === null) {
            return;
        }
        $this->mail->send([
            'event' => $template, 'template_code' => $template, 'recipient_address' => $to['email'], 'recipient_contact_id' => $to['contact_id'],
            'customer_id' => $request->customer_id, 'brand_id' => $service->brand_id, 'entity_type' => 'service_request', 'entity_id' => $request->id,
            'dedupe_key' => "{$template}:{$request->id}",
            'variables' => [
                'cliente' => $to['name'], 'servicio' => (string) ($service->label ?: $service->code), 'plan' => (string) $request->toPlan?->name,
                'fecha' => (string) $request->effective_on?->format('d/m/Y'), 'motivo' => (string) $request->resolution_note, 'enlace' => rtrim((string) config('hub.portal.url'), '/'),
            ],
        ]);
    }

    /** Tarea para el personal y aviso en la campana; una sola tarea por solicitud. */
    public function toStaff(ServiceRequest $request, string $permission, string $title, string $description): void
    {
        if ($request->task_id === null) {
            $task = $this->tasks->create(['title' => $title, 'description' => $description, 'priority' => 'high', 'customer_id' => $request->customer_id, 'service_id' => $request->service_id]);
            $task->forceFill(['source_type' => 'change_request', 'source_id' => $request->id])->save();
            $request->forceFill(['task_id' => $task->id])->save();
        }
        $org = (string) $request->organization_id;
        DB::afterCommit(fn () => rescue(fn () => $this->notifier->toPermission($org, $permission, 'service_request', $title, $description, '#solicitudes-servicio')));
    }

    /** Comprobante sin pagar del servicio, o borrador de renovación aún no emitido. */
    public function unpaidInvoice(string $serviceId): ?Invoice
    {
        return Invoice::query()->whereIn('id', DB::table('invoice_items')->where('service_id', $serviceId)->select('invoice_id'))
            ->whereIn('status', ['draft', ...PaymentService::OPEN_STATUSES])
            ->whereRaw("coalesce(custom->>'issue_on_payment', '') <> 'true'")->orderBy('due_date')->first();
    }
}
