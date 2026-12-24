<?php

declare(strict_types=1);

namespace App\Modules\Services\Services;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceRequest;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/** Cancelación pedida por el cliente (RN-SRV-036): la confirma una persona y no borra nada por sí sola. */
final class CancellationService
{
    public function __construct(
        private readonly ServiceRequestStore $requests,
        private readonly ServiceLifecycle $lifecycle,
        private readonly InvoiceService $invoices,
        private readonly EInvoiceConnector $einvoices,
        private readonly SettingsReader $settings,
    ) {}

    /** @return array{available: bool, reason: ?string, due_date: ?string} */
    public function options(Service $service): array
    {
        try {
            $this->assertCancellable($service);
        } catch (ProblemException $e) {
            return ['available' => false, 'reason' => $e->getMessage(), 'due_date' => null];
        }

        return ['available' => true, 'reason' => null, 'due_date' => $service->commercial_due_date?->toDateString()];
    }

    /** @param 'end_of_period'|'immediate' $when */
    public function request(Service $service, string $when, string $reason): ServiceRequest
    {
        return DB::transaction(function () use ($service, $when, $reason): ServiceRequest {
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            $this->assertCancellable($service);
            $due = $service->commercial_due_date;
            $on = $when === 'end_of_period' && $due !== null && $due->isFuture() ? $due->toDateString() : today()->toDateString();
            $request = $this->requests->create($service, ['type' => 'cancellation', 'status' => 'requested', 'effective_on' => $on, 'reason' => $reason]);
            $this->requests->toStaff($request, 'services.service.delete', 'Confirmar la cancelación de '.$service->code,
                'El cliente pide cancelar «'.$service->label.'» '.($on === today()->toDateString() ? 'cuanto antes' : 'al vencer, el '.$due->format('d/m/Y')).'. Motivo: '.$reason);

            return $request;
        });
    }

    /** El personal la confirma: se cancela hoy o queda programada, y deja de renovarse. */
    public function approve(ServiceRequest $request): ServiceRequest
    {
        $this->assertPending($request);

        return DB::transaction(function () use ($request): ServiceRequest {
            $reviewed = ['reviewed_by' => auth()->id(), 'reviewed_at' => now()];
            $service = Service::query()->lockForUpdate()->findOrFail($request->service_id);
            if ($request->effective_on->lte(today())) {
                $request = $this->requests->move($request, 'completed', $reviewed);
                $this->close($service, $request);

                return $request;
            }
            $request = $this->requests->move($request, 'scheduled', $reviewed);
            $service->forceFill(['auto_renew' => false])->save();
            // La renovación que ya se hubiera facturado y nadie pagó deja de tener sentido.
            $this->invoices->cancelForService((string) $service->id, 'El cliente canceló la renovación', $this->einvoices);

            return $request;
        });
    }

    public function reject(ServiceRequest $request, string $note): ServiceRequest
    {
        $this->assertPending($request);

        return $this->requests->move($request, 'rejected', ['resolution_note' => $note, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
    }

    /** El cliente se arrepiente antes de la fecha. */
    public function withdraw(ServiceRequest $request): ServiceRequest
    {
        if (! in_array($request->status, ['requested', 'scheduled'], true)) {
            throw new ProblemException(409, 'invalid_transition', 'Esta solicitud ya no se puede anular.', ['status' => $request->status]);
        }

        return DB::transaction(function () use ($request): ServiceRequest {
            $scheduled = $request->status === 'scheduled';
            $request = $this->requests->move($request, 'cancelled');
            if ($scheduled) {
                Service::query()->lockForUpdate()->findOrFail($request->service_id)->forceFill(['auto_renew' => true])->save();
            }

            return $request;
        });
    }

    /** Llegó la fecha programada. */
    public function execute(ServiceRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            $service = Service::query()->lockForUpdate()->findOrFail($request->service_id);
            $this->close($service, $this->requests->move($request, 'completed'));
        });
    }

    /** ¿El servicio se cancela antes de que empiece ese periodo? Entonces no se factura. */
    public static function endsBefore(string $serviceId, string $periodStart): bool
    {
        return ServiceRequest::query()->where('service_id', $serviceId)->where('type', 'cancellation')->where('status', 'scheduled')->where('effective_on', '<=', $periodStart)->exists();
    }

    private function close(Service $service, ServiceRequest $request): void
    {
        if (in_array($service->status, ['active', 'suspended'], true)) {
            $this->lifecycle->transition($service, 'cancel', 'Cancelación pedida por el cliente. Motivo: '.$request->reason, null, 'system');
        }
    }

    private function assertPending(ServiceRequest $request): void
    {
        if ($request->type !== 'cancellation' || $request->status !== 'requested') {
            throw new ProblemException(409, 'invalid_transition', 'Esta solicitud ya fue atendida.', ['status' => $request->status]);
        }
    }

    private function assertCancellable(Service $service): void
    {
        if (! $this->settings->bool('portal.actions.cancellation.enabled', true)) {
            throw new ProblemException(409, 'action_disabled', 'Para cancelar este servicio, escríbanos.');
        }
        if (! in_array($service->status, ['active', 'suspended'], true)) {
            throw new ProblemException(409, 'service_not_eligible', 'Solo se cancela un servicio activo o suspendido.');
        }
        if ($this->requests->open((string) $service->id) !== null) {
            throw new ProblemException(409, 'request_open', 'Este servicio ya tiene una solicitud en curso.');
        }
    }
}
