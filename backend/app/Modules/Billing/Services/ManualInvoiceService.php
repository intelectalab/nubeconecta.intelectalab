<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Factura o boleta manual (M-BIL P-BIL-04): documento nuevo con líneas libres,
 * sin `references_invoice_id` y sin pedido ni servicio. Nace `draft` y, si se
 * pide, se emite en la misma transacción con `InvoiceService::issue()`
 * (docs/03 §3, `draft → issued`; numeración con `hub_take_document_number()`).
 * Cualquier fallo de emisión (p. ej. sin serie) revierte también el borrador.
 */
final class ManualInvoiceService
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{customer_id: string, brand_id: string, type: string, currency: string, tax_treatment: string, due_date?: ?string, notes?: ?string, items: list<array<string, mixed>>}  $data
     */
    public function create(array $data, bool $issue): Invoice
    {
        return DB::transaction(function () use ($data, $issue): Invoice {
            $items = array_map(static fn (array $i): array => [
                'description' => (string) $i['description'],
                'quantity' => (string) ($i['quantity'] ?? 1),
                'unit_price_minor' => (int) $i['unit_price_minor'],
            ], $data['items']);

            $invoice = $this->invoices->draftManual(
                $data['customer_id'], $data['brand_id'], $data['type'], $data['currency'], $data['tax_treatment'],
                $data['due_date'] ?? null, $items, $data['notes'] ?? null,
            );
            $this->audit->record('invoice.manual_created', 'invoice', $invoice->id, null, $invoice->refresh()->attributesToArray(),
                ['issue' => $issue], $invoice->customer_id);

            return $issue ? $this->invoices->issue($invoice, null) : $invoice;
        });
    }
}
