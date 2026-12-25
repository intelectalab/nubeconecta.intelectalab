<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentCheckout;
use App\Shared\Settings\SettingsReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Borradores de la compra en línea (RN-BIL-074 y RN-BIL-075), en la organización en contexto:
 * emite y aplica los que se cobraron pero no se pudieron emitir, y descarta los que nadie pagó
 * tras preguntar a la pasarela por cada intento.
 */
final class OnlineDraftService
{
    private const BATCH = 100;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly CardPaymentService $cards,
        private readonly SettingsReader $settings,
    ) {}

    public function review(): void
    {
        foreach ($this->paidWithoutInvoice() as $row) {
            rescue(fn () => $this->settle((string) $row->invoice_id, (string) $row->payment_id, (int) $row->amount_minor));
        }
        if (! $this->cards->enabled()) {
            return; // sin pasarela no se puede confirmar que nadie pagó
        }
        // Nunca antes de la ventana en que un reenvío del mismo carrito reusa el borrador (24 h).
        $hours = max(24, $this->settings->int('billing.card_gateway.unpaid_draft_hours', 72));
        $drafts = Invoice::query()->where('status', 'draft')->whereRaw("custom->>'issue_on_payment' = 'true'")
            ->where('created_at', '<', now()->subHours($hours))->orderBy('created_at')->limit(self::BATCH)->pluck('id');
        foreach ($drafts as $id) {
            try {
                $this->discardIfUnpaid((string) $id);
            } catch (Throwable $e) {
                report($e); // la pasarela no respondió: se conserva y se reintenta
            }
        }
    }

    /** Cobros confirmados de una compra en línea que no llegaron a aplicarse a su comprobante. */
    private function paidWithoutInvoice(): iterable
    {
        return Invoice::query()->toBase()
            ->join('payment_checkouts as c', fn ($j) => $j->on('c.organization_id', '=', 'invoices.organization_id')->where('c.status', 'approved')->whereRaw('invoices.id::text = any(c.invoice_ids::text[])'))
            ->join('payments as p', fn ($j) => $j->on('p.id', '=', 'c.payment_id')->where('p.status', 'validated'))
            ->whereIn('invoices.status', ['draft', ...PaymentService::OPEN_STATUSES])->whereRaw("invoices.custom->>'issue_on_payment' = 'true'")
            ->whereNotExists(fn ($q) => $q->from('payment_allocations as a')->whereColumn('a.payment_id', 'p.id')->whereColumn('a.invoice_id', 'invoices.id'))
            ->limit(self::BATCH)->get(['invoices.id as invoice_id', 'p.id as payment_id', DB::raw('c.amount_minor - c.surcharge_minor as amount_minor')]);
    }

    private function settle(string $invoiceId, string $paymentId, int $amountMinor): void
    {
        DB::transaction(function () use ($invoiceId, $paymentId, $amountMinor): void {
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
            if ($invoice->status === 'draft') {
                $invoice = $this->invoices->issue($invoice, null);
            }
            $this->payments->applyLate($payment, $invoice, min($amountMinor, (int) $invoice->balance_minor));
        });
    }

    /**
     * El cliente dejó esta compra: se descarta ya, sin esperar el plazo. false si hay un pago hecho o en proceso.
     */
    public function abandon(string $invoiceId): bool
    {
        if (Invoice::query()->where('status', 'draft')->find($invoiceId) !== null) {
            $this->discardIfUnpaid($invoiceId, true);
        }

        return Invoice::query()->find($invoiceId) === null;
    }

    private function discardIfUnpaid(string $id, bool $evenIfLinkAlive = false): void
    {
        $attempts = static fn (): Builder => PaymentCheckout::query()->whereRaw('? = any(invoice_ids::text[])', [$id])->orderBy('id');
        foreach ($attempts()->whereNotNull('external_session_id')->whereIn('status', ['created', 'cancelled'])->get() as $checkout) {
            $this->cards->recheck($checkout);
        }
        DB::transaction(function () use ($id, $attempts, $evenIfLinkAlive): void {
            // Mismo orden de bloqueo que la confirmación del pago: intento y luego comprobante.
            $live = $attempts()->lockForUpdate()->get();
            $alive = $live->contains(fn (PaymentCheckout $c): bool => in_array($c->outcome(), $evenIfLinkAlive ? ['approved', 'pending'] : ['approved', 'pending', 'created'], true));
            $invoice = Invoice::query()->lockForUpdate()->find($id);
            if ($alive || $invoice === null || ! $invoice->awaitsOnlinePayment()) {
                return;
            }
            $live->where('status', 'created')->each(fn (PaymentCheckout $c) => $c->forceFill(['status' => 'cancelled'])->save());
            $custom = (array) $invoice->custom;
            $this->invoices->discardDraft($invoice, 'Compra en línea sin pagar');
            if (! empty($custom['coupon_code']) && ! empty($custom['coupon_discount_minor'])) {
                DB::table('coupons')->where('organization_id', $invoice->organization_id)->whereRaw('lower(code) = lower(?)', [$custom['coupon_code']])
                    ->where('uses_count', '>', 0)->update(['uses_count' => DB::raw('uses_count - 1'), 'updated_at' => now()]);
            }
        });
    }
}
