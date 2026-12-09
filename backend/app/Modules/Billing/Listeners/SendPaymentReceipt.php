<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Support\InvoiceNotificationHelper;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\NotificationService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Pago recibido → envía al cliente la confirmación/recibo de la factura pagada.
 * Omite el checkout de autoservicio (ya recibe checkout.purchase_confirmation).
 * Dedupe por (factura + paid_at) para permitir un nuevo recibo si la factura se anuló y volvió a pagarse.
 */
final class SendPaymentReceipt implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly NotificationService $notifications,
    ) {}

    public function handle(InvoicePaid $event): void
    {
        $this->organization->set($event->organizationId);
        $invoice = Invoice::query()->find($event->invoiceId);
        if ($invoice === null) {
            return;
        }
        $custom = (array) $invoice->custom;
        if (! empty($custom['self_service'])) {
            return;
        }
        $customer = Customer::query()->find($invoice->customer_id);
        if ($customer === null || (string) $customer->email === '') {
            return;
        }

        $paidAt = optional($invoice->paid_at)->format('d/m/Y') ?? now()->format('d/m/Y');

        try {
            $this->notifications->send([
                'template_code' => 'billing.payment_received',
                'event' => 'billing.payment_received',
                'recipient_address' => (string) $customer->email,
                'customer_id' => $customer->id,
                'brand_id' => $invoice->brand_id,
                'locale' => $customer->locale ?? 'es',
                'entity_type' => 'invoice',
                'entity_id' => $invoice->id,
                'dedupe_key' => 'invoice-paid:'.$invoice->id.':'.optional($invoice->paid_at)->toIso8601String(),
                'variables' => [
                    'cliente' => (string) $customer->legal_name,
                    'numero' => $invoice->fullNumber() ?? '',
                    'fecha' => $paidAt,
                    'total' => InvoiceNotificationHelper::money((int) $invoice->total_minor, $invoice->currency),
                    'detalle' => InvoiceNotificationHelper::detalle($invoice),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el recibo de pago', ['invoice_id' => $invoice->id, 'error' => $e->getMessage()]);
        }
    }
}
