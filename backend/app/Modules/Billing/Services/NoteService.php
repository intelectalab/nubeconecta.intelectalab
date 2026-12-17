<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Events\InvoiceVoided;
use App\Modules\Billing\Events\NoteIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Support\NoteReasons;
use App\Modules\Orders\Services\OrderTotals;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Notas de crédito y débito enlazadas (M-BIL P-BIL-04, RN-BIL-017): un
 * comprobante emitido nunca se edita; se corrige con una nota. La nota nace en
 * borrador y se emite en la misma transacción con `InvoiceService::issue()`
 * (serie del tipo, número con `hub_take_document_number()` y bloqueo de serie).
 *
 * - Crédito: reduce el saldo del comprobante corregido (nunca sus líneas ni su total);
 *   si lo deja en cero sin pagos aplicados, `issued → void` (docs/03 §3, "nota de
 *   crédito total"). El excedente sobre el saldo (ya cobrado) queda como saldo a
 *   favor del cliente (`credit_balances`). La nota no genera saldo propio.
 * - Débito: documento cobrable con su propio saldo (como una factura).
 */
final class NoteService
{
    /** Comprobantes sobre los que se emiten notas (no sobre otras notas). */
    private const CORRECTABLE_TYPES = ['invoice', 'receipt'];

    private const CORRECTABLE_STATUSES = ['issued', 'partially_paid', 'paid', 'overdue'];

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{reason_code: string, reason: string, items?: list<array<string, mixed>>}  $data
     */
    public function create(string $type, string $originalId, array $data): Invoice
    {
        if (! in_array($type, ['credit_note', 'debit_note'], true)) {
            throw new \InvalidArgumentException("Tipo de nota inválido: {$type}");
        }

        return DB::transaction(function () use ($type, $originalId, $data): Invoice {
            $original = Invoice::query()->lockForUpdate()->findOrFail($originalId);
            $this->assertCorrectable($original);

            $code = (string) $data['reason_code'];
            if (! array_key_exists($code, NoteReasons::for($type))) {
                throw ProblemException::validation(['reason_code' => ['Motivo no válido para este tipo de nota.']]);
            }

            $lines = $this->buildLines($type, $original, $code, $data['items'] ?? []);
            $total = array_sum(array_column($lines, 'total_minor'));
            if ($total < 1) {
                throw ProblemException::validation(['items' => ['La nota debe tener un importe mayor que cero.']]);
            }

            if ($type === 'credit_note') {
                $creditable = $original->total_minor - $this->creditedTotal($original);
                if ($total > $creditable) {
                    throw new ProblemException(422, 'note_exceeds_balance', "La nota de crédito supera lo acreditable del comprobante ({$creditable}).", ['creditable_minor' => $creditable]);
                }
                if (in_array($code, NoteReasons::CREDIT_TOTAL, true) && $total !== $original->total_minor) {
                    throw new ProblemException(422, 'note_reason_requires_total', 'Este motivo exige acreditar el total del comprobante, sin notas de crédito previas.');
                }
            }

            $note = $this->draft($type, $original, $code, (string) $data['reason'], $lines);
            $note = $this->invoices->issue($note, null);

            if ($type === 'credit_note') {
                $this->applyCredit($note, $original);
            }
            $original->refresh();
            $this->audit->record("invoice.{$type}_issued", 'invoice', $note->id, null, $note->refresh()->attributesToArray(),
                ['original_invoice_id' => $original->id, 'original_number' => $original->fullNumber(), 'reason_code' => $code], $note->customer_id);
            NoteIssued::dispatch($note->organization_id, $note->id, $type, $original->id, $note->customer_id, $original->status);

            return $note;
        });
    }

    private function assertCorrectable(Invoice $original): void
    {
        if (! in_array($original->type, self::CORRECTABLE_TYPES, true)) {
            throw new ProblemException(409, 'invalid_transition', 'Solo se emiten notas sobre facturas o boletas.', ['type' => $original->type]);
        }
        if (! in_array($original->status, self::CORRECTABLE_STATUSES, true)) {
            throw new ProblemException(409, 'invalid_transition', "Solo se emiten notas sobre comprobantes emitidos (estado actual: {$original->status}).", ['status' => $original->status]);
        }
        if (in_array($original->fiscal_status, ['rejected', 'voided'], true)) {
            throw new ProblemException(409, 'invalid_transition', 'El comprobante fue rechazado o dado de baja: no admite notas.', ['fiscal_status' => $original->fiscal_status]);
        }
    }

    /** Suma de notas de crédito vigentes (no anuladas) del comprobante. */
    private function creditedTotal(Invoice $original): int
    {
        return (int) Invoice::query()->where('references_invoice_id', $original->id)->where('type', 'credit_note')
            ->where('status', '!=', 'void')->sum('total_minor');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>> líneas con importes en céntimos (IGV de la tasa del comprobante corregido)
     */
    private function buildLines(string $type, Invoice $original, string $code, array $items): array
    {
        $original->loadMissing('items');
        if ($items === []) {
            if ($type !== 'credit_note' || ! in_array($code, NoteReasons::CREDIT_TOTAL, true)) {
                throw ProblemException::validation(['items' => ['Indique al menos una línea.']]);
            }

            // Anulación o devolución total: se acreditan las mismas líneas del comprobante.
            return $original->items->map(fn (InvoiceItem $i) => [
                'kind' => $i->kind === 'late_fee' || $i->kind === 'payment_surcharge' ? $i->kind : 'adjustment', 'description' => $i->description,
                'quantity' => (string) $i->quantity, 'unit_price_minor' => $i->unit_price_minor, 'subtotal_minor' => $i->subtotal_minor,
                'tax_rate_id' => $i->tax_rate_id, 'tax_minor' => $i->tax_minor, 'total_minor' => $i->total_minor,
                'service_id' => $i->service_id, 'subscription_id' => $i->subscription_id, 'product_id' => $i->product_id,
            ])->values()->all();
        }

        $rate = (string) ($original->custom['tax_rate_percent'] ?? '0');
        $taxRateId = $original->items->first(fn (InvoiceItem $i) => $i->tax_rate_id !== null)?->tax_rate_id;
        $taxed = $original->tax_treatment === 'taxed' && $taxRateId !== null;
        $kind = $type === 'debit_note' && $code === '01' ? 'late_fee' : 'adjustment';

        $built = [];
        foreach ($items as $item) {
            $amount = OrderTotals::lineAmount((string) ($item['quantity'] ?? 1), (int) $item['unit_price_minor']);
            $built[] = ['kind' => $kind, 'description' => (string) $item['description'], 'quantity' => (string) ($item['quantity'] ?? 1),
                'unit_price_minor' => (int) $item['unit_price_minor'], 'subtotal_minor' => $amount, 'taxed' => $taxed,
                'tax_rate_id' => $taxed ? $taxRateId : null, 'service_id' => null, 'subscription_id' => null, 'product_id' => null];
        }
        $totals = OrderTotals::compute(array_map(fn (array $l) => ['amount_minor' => $l['subtotal_minor'], 'taxed' => $l['taxed']], $built), $taxed ? $rate : '0');
        $taxes = InvoiceService::distributeTax(array_map(fn (array $l) => ['amount_minor' => $l['subtotal_minor'], 'taxed' => $l['taxed']], $built), $taxed ? $rate : '0', $totals['tax_minor']);
        foreach ($built as $i => &$line) {
            $line['tax_minor'] = $taxes[$i];
            $line['total_minor'] = $line['subtotal_minor'] + $taxes[$i];
        }

        return $built;
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function draft(string $type, Invoice $original, string $code, string $reason, array $lines): Invoice
    {
        $subtotal = array_sum(array_column($lines, 'subtotal_minor'));
        $tax = array_sum(array_column($lines, 'tax_minor'));
        $note = new Invoice;
        $note->forceFill([
            'legal_entity_id' => $original->legal_entity_id, 'brand_id' => $original->brand_id, 'customer_id' => $original->customer_id,
            'type' => $type, 'status' => 'draft', 'fiscal_status' => 'not_applicable', 'tax_treatment' => $original->tax_treatment,
            'currency' => trim((string) $original->currency), 'subtotal_minor' => $subtotal, 'discount_minor' => 0, 'tax_minor' => $tax,
            'total_minor' => $subtotal + $tax, 'balance_minor' => 0, 'references_invoice_id' => $original->id, 'note_reason' => $reason,
            'locale' => $original->locale,
            'custom' => ['origin' => 'note', 'note_reason_code' => $code, 'tax_rate_percent' => $original->custom['tax_rate_percent'] ?? null],
        ])->save();
        foreach ($lines as $i => $line) {
            $item = new InvoiceItem;
            $item->forceFill([
                'invoice_id' => $note->id, 'kind' => $line['kind'], 'service_id' => $line['service_id'], 'subscription_id' => $line['subscription_id'],
                'product_id' => $line['product_id'], 'description' => $line['description'], 'quantity' => $line['quantity'],
                'unit_price_minor' => $line['unit_price_minor'], 'discount_minor' => 0, 'subtotal_minor' => $line['subtotal_minor'],
                'tax_rate_id' => $line['tax_rate_id'], 'tax_minor' => $line['tax_minor'], 'total_minor' => $line['total_minor'],
                'currency' => $note->currency, 'sort_order' => $i,
            ])->save();
        }

        return $note;
    }

    /**
     * Aplica la nota de crédito emitida: la nota no se cobra (saldo 0) y su importe
     * baja el saldo del comprobante corregido; el excedente ya cobrado pasa a saldo a favor.
     */
    private function applyCredit(Invoice $note, Invoice $original): void
    {
        $apply = min($note->total_minor, $original->balance_minor);
        $excess = $note->total_minor - $apply;

        $note->forceFill(['balance_minor' => 0])->save();

        if ($apply > 0) {
            $before = $original->only(['status', 'balance_minor']);
            $newBalance = $original->balance_minor - $apply;
            $attrs = ['balance_minor' => $newBalance];
            if ($newBalance === 0) {
                $hasPayments = $original->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'validated'))->exists();
                if ($hasPayments) {
                    // Saldo saldado entre pagos y nota; sin `InvoicePaid` (renovaría servicios sin cobro).
                    $attrs += ['status' => 'paid', 'paid_at' => now()];
                } else {
                    // docs/03 §3: issued → void por nota de crédito total.
                    $attrs += ['status' => 'void', 'voided_at' => now(), 'void_reason' => 'Nota de crédito '.$note->fullNumber()];
                }
            }
            $original->forceFill($attrs)->save();
            $this->audit->record('invoice.credited', 'invoice', $original->id, $before, $original->only(['status', 'balance_minor']),
                ['credit_note_id' => $note->id, 'amount_minor' => $apply], $original->customer_id);
            if (($attrs['status'] ?? null) === 'void') {
                InvoiceVoided::dispatch($original->organization_id, $original->id, $original->customer_id);
            }
        }

        if ($excess > 0) {
            DB::table('credit_balances')->insert([
                'id' => (string) Str::uuid7(), 'organization_id' => $note->organization_id, 'customer_id' => $note->customer_id,
                'direction' => 'credit', 'amount_minor' => $excess, 'currency' => trim((string) $note->currency),
                'source_type' => 'credit_note', 'source_id' => $note->id, 'invoice_id' => $original->id,
                'notes' => 'Excedente de la nota de crédito '.$note->fullNumber(), 'created_by' => $note->created_by, 'updated_by' => $note->created_by,
            ]);
        }
    }
}
