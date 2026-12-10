<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Settings\Services\BusinessCalendar;
use App\Modules\Support\Models\PrivacyRequest;
use App\Modules\Support\Models\Ticket;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Alta de una solicitud del titular de datos (ARCO, Ley 29733): asigna el
 * correlativo PRV por organización, abre el ticket interno con el plazo legal,
 * crea la solicitud, deja la auditoría y envía el acuse de recibo (best-effort).
 *
 * Etiqueta de los tipos ARCO para el asunto del ticket y el acuse.
 */
final class PrivacyRequestRegistrar
{
    private const TYPE_LABELS = [
        'access' => 'acceso',
        'rectification' => 'rectificación',
        'cancellation' => 'cancelación',
        'opposition' => 'oposición',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
    ) {}

    /**
     * @param  object  $brand  fila de brands con ->id (la organización ya está fijada en CurrentOrganization)
     * @param  array<string,mixed>  $attributes  request_type, requester_name, requester_email, requester_document_type, requester_document_number, customer_id?, detail, channel?
     */
    public function register(object $brand, array $attributes, int $responseDays): PrivacyRequest
    {
        $org = $this->organization->id();
        $channel = (string) ($attributes['channel'] ?? 'email');
        unset($attributes['channel']);

        $request = DB::transaction(function () use ($brand, $attributes, $responseDays, $org, $channel): PrivacyRequest {
            $received = now();
            $due = $this->dueDate($received, $responseDays);
            $label = self::TYPE_LABELS[$attributes['request_type']] ?? $attributes['request_type'];

            DB::table('code_sequences')->insertOrIgnore(['organization_id' => $org, 'entity' => 'privacy_request', 'prefix' => 'PRV', 'padding' => 6, 'next_value' => 1]);
            DB::table('code_sequences')->insertOrIgnore(['organization_id' => $org, 'entity' => 'ticket', 'prefix' => 'TIC', 'padding' => 6, 'next_value' => 1]);
            $code = DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'privacy_request'])->code;

            $ticket = Ticket::query()->create([
                'number' => DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'ticket'])->code,
                'brand_id' => $brand->id,
                'customer_id' => $attributes['customer_id'] ?? null,
                'type' => 'request',
                'status' => 'open',
                'priority' => 'high',
                'channel' => $channel,
                'subject' => "Solicitud de datos personales ({$label}) {$code}",
                'resolution_due_at' => $due,
            ]);

            $record = PrivacyRequest::query()->create(array_merge($attributes, [
                'brand_id' => $brand->id,
                'code' => $code,
                'status' => 'received',
                'received_at' => $received,
                'due_at' => $due,
                'ticket_id' => $ticket->id,
            ]));

            $this->audit->record('privacy_request.created', 'privacy_request', $record->id, null, $record->refresh()->attributesToArray());

            return $record;
        });

        $this->notifyAck($request);

        return $request;
    }

    /**
     * Vencimiento del plazo legal en días hábiles (calendario del negocio si está
     * configurado; si no, días calendario para no bloquear el registro).
     */
    private function dueDate(CarbonInterface $from, int $days): CarbonInterface
    {
        try {
            return app(BusinessCalendar::class)->addBusinessDays($from, $days);
        } catch (\RuntimeException) {
            return $from->copy()->addDays($days);
        }
    }

    private function notifyAck(PrivacyRequest $request): void
    {
        try {
            app(NotificationService::class)->send([
                'event' => 'privacy_request.received',
                'template_code' => 'privacy_request.received',
                'recipient_address' => $request->requester_email,
                'customer_id' => $request->customer_id,
                'brand_id' => $request->brand_id,
                'entity_type' => 'privacy_request',
                'entity_id' => $request->id,
                'dedupe_key' => 'privacy:'.$request->id.':received',
                'variables' => ['codigo' => $request->code, 'nombre' => $request->requester_name],
            ]);
        } catch (\Throwable $e) {
            try {
                Log::warning('notify falló', ['event' => 'privacy_request.received', 'error' => $e->getMessage()]);
            } catch (\Throwable) { /* logging no disponible */
            }
        }
    }
}
