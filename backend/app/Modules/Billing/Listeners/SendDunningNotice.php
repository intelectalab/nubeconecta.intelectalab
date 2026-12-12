<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Events\DunningNoticeDue;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Support\InvoiceNotificationHelper;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\NotificationService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pone el canal de correo a la secuencia de cobranza ya existente: cada etapa
 * send_notice (recordatorios de renovación antes del vencimiento, aviso del día de
 * vencimiento y aviso de posible suspensión por atraso) deja una fila en dunning_events
 * con la plantilla y el destinatario; aquí se envía y se marca detail.delivery.
 *
 * Dedupe por cliente + etapa + día (no por factura): si un cliente tiene varias
 * facturas en la misma etapa el mismo día (p. ej. un checkout reenviado que generó
 * duplicadas), recibe UN solo aviso de cobranza en vez de uno por factura.
 */
final class SendDunningNotice implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly NotificationService $notifications,
    ) {}

    public function handle(DunningNoticeDue $event): void
    {
        $this->organization->set($event->organizationId);

        $row = DB::table('dunning_events')->where('id', $event->dunningEventId)->first();
        if ($row === null) {
            return;
        }
        /** @var array<string,mixed> $detail */
        $detail = json_decode((string) $row->detail, true, 512, JSON_THROW_ON_ERROR) ?: [];
        $template = (string) ($detail['template'] ?? '');
        if ($template === '') {
            return;
        }

        $invoice = Invoice::query()->find($event->invoiceId);
        if ($invoice === null) {
            return;
        }
        $customer = Customer::query()->find($invoice->customer_id);

        $recipient = trim((string) ($detail['recipient'] ?? '')) ?: (string) ($customer->email ?? '');
        if ($recipient === '') {
            $this->mark($event->dunningEventId, $detail, 'no_recipient');

            return;
        }

        $offset = (int) ($detail['offset_days'] ?? 0);

        // Un aviso por cliente + etapa + día: varias facturas del mismo cliente en la misma
        // etapa el mismo día colapsan en un único correo (NotificationService dedupe por esta clave).
        $day = substr((string) $row->scheduled_for, 0, 10);
        $dedupeKey = 'dunning:'.$invoice->customer_id.':'.$row->dunning_stage_id.':'.$day;

        try {
            $this->notifications->send([
                'template_code' => $template,
                'event' => $template,
                'recipient_address' => $recipient,
                'customer_id' => $invoice->customer_id,
                'brand_id' => $invoice->brand_id,
                'locale' => $customer->locale ?? 'es',
                'entity_type' => 'invoice',
                'entity_id' => $invoice->id,
                'dedupe_key' => $dedupeKey,
                'variables' => [
                    'cliente' => (string) ($customer->legal_name ?? ''),
                    'numero' => $invoice->fullNumber() ?? '',
                    'vence' => optional($invoice->due_date)->format('d/m/Y') ?? '—',
                    'total' => InvoiceNotificationHelper::money((int) $invoice->total_minor, $invoice->currency),
                    'saldo' => InvoiceNotificationHelper::money((int) $invoice->balance_minor, $invoice->currency),
                    'dias' => (string) abs($offset),
                ],
            ]);
            $this->mark($event->dunningEventId, $detail, 'sent');
        } catch (\Throwable $e) {
            $this->mark($event->dunningEventId, $detail, 'failed');
            Log::warning('No se pudo enviar el aviso de cobranza', ['dunning_event_id' => $event->dunningEventId, 'error' => $e->getMessage()]);
        }
    }

    /** @param array<string,mixed> $detail */
    private function mark(string $id, array $detail, string $delivery): void
    {
        $detail['delivery'] = $delivery;
        DB::table('dunning_events')->where('id', $id)->update([
            'detail' => json_encode($detail, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }
}
