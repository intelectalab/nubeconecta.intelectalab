<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Support\InvoiceNotificationHelper;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\NotificationService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Factura emitida → avisa al cliente con el monto, el vencimiento y el detalle.
 * Omite el checkout de autoservicio (ya recibe checkout.purchase_confirmation) y las
 * facturas sin saldo. Best-effort: un fallo de correo no rompe la emisión (evento tras commit).
 */
final class SendInvoiceIssuedNotice implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly NotificationService $notifications,
    ) {}

    public function handle(InvoiceIssued $event): void
    {
        $this->organization->set($event->organizationId);
        $invoice = Invoice::query()->find($event->invoiceId);
        if ($invoice === null) {
            return;
        }
        $custom = (array) $invoice->custom;
        if (! empty($custom['self_service']) || (int) $invoice->balance_minor <= 0) {
            return;
        }
        $customer = Customer::query()->find($invoice->customer_id);
        if ($customer === null || (string) $customer->email === '') {
            return;
        }

        try {
            $this->notifications->send([
                'template_code' => 'billing.invoice_issued',
                'event' => 'billing.invoice_issued',
                'recipient_address' => (string) $customer->email,
                'customer_id' => $customer->id,
                'brand_id' => $invoice->brand_id,
                'locale' => $customer->locale ?? 'es',
                'entity_type' => 'invoice',
                'entity_id' => $invoice->id,
                'variables' => [
                    'cliente' => (string) $customer->legal_name,
                    'numero' => $invoice->fullNumber() ?? '',
                    'fecha' => optional($invoice->issue_date)->format('d/m/Y') ?? now()->format('d/m/Y'),
                    'vence' => optional($invoice->due_date)->format('d/m/Y') ?? '—',
                    'total' => InvoiceNotificationHelper::money((int) $invoice->total_minor, $invoice->currency),
                    'saldo' => InvoiceNotificationHelper::money((int) $invoice->balance_minor, $invoice->currency),
                    'detalle' => InvoiceNotificationHelper::detalle($invoice),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el aviso de factura emitida', ['invoice_id' => $invoice->id, 'error' => $e->getMessage()]);
        }
    }
}
