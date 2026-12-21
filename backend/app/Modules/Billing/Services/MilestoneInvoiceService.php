<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\MilestoneInvoicer;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Customers\Models\Customer;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Factura de un hito de proyecto a medida (RN-WRK-003): un cargo único, de una línea, a la marca de origen del
 * cliente, emitido con `InvoiceService::issue()` (serie y número con `hub_take_document_number()`). El hito queda
 * referenciado en `invoices.custom.work_milestone_id`; un reintento devuelve el mismo comprobante.
 */
final class MilestoneInvoiceService implements MilestoneInvoicer
{
    public function __construct(private readonly InvoiceService $invoices, private readonly AuditLogger $audit) {}

    public function invoiceOneTimeCharge(array $charge): array
    {
        return DB::transaction(function () use ($charge): array {
            $existing = Invoice::query()->whereRaw("custom->>'work_milestone_id' = ?", [$charge['reference_id']])->where('status', '<>', 'void')->first();
            if ($existing !== null) {
                return ['invoice_id' => $existing->id, 'created' => false];
            }
            if ($charge['amount_minor'] < 1) {
                throw ProblemException::validation(['amount_minor' => ['El monto a facturar debe ser mayor que cero.']]);
            }
            $customer = Customer::query()->findOrFail($charge['customer_id']);
            $invoice = $this->invoices->draftManual(
                $customer->id, (string) $customer->origin_brand_id, InvoiceService::typeFor($customer), $charge['currency'],
                $customer->tax_treatment === 'export' ? 'export' : 'taxed', null,
                [['description' => $charge['description'], 'quantity' => '1', 'unit_price_minor' => $charge['amount_minor']]], null,
            );
            $invoice->forceFill(['custom' => array_merge($invoice->custom ?? [], ['origin' => 'work_milestone', 'work_milestone_id' => $charge['reference_id']])])->save();
            $this->audit->record('invoice.milestone_created', 'invoice', $invoice->id, null, $invoice->refresh()->attributesToArray(),
                ['work_milestone_id' => $charge['reference_id']], $customer->id);
            $invoice = $this->invoices->issue($invoice, null);

            return ['invoice_id' => $invoice->id, 'created' => true];
        });
    }
}
