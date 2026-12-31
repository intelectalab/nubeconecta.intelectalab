<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\CardGatewayConnector;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\PaymentCheckout;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/**
 * Pago con tarjeta desde el portal (M-BIL §10, D-18 = Mercado Pago Checkout Pro).
 * 1) start(): intento en payment_checkouts por el saldo (más recargo si
 *    billing.card_gateway.pass_to_customer = true) y preferencia en la pasarela.
 * 2) confirm(): con el id de pago (retorno del portal o webhook) se CONSULTA la
 *    pasarela; aprobado y con referencia, importe y moneda coincidentes → pago
 *    validado y aplicado. Rechazado/pendiente → solo el intento. Idempotente.
 */
final class CardPaymentService
{
    private PaymentMethod|false|null $method = false;

    /** @var array<string, CardGatewayConnector> conector por organización dentro de la petición */
    private array $gatewayByOrg = [];

    public function __construct(
        private readonly CardGatewayResolver $gateways,
        private readonly CurrentOrganization $organization,
        private readonly PaymentService $payments,
        private readonly AuditLogger $audit,
        private readonly SettingsReader $settings,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * Pasarela de la organización EN CONTEXTO (D-46): el inquilino cobra con la suya; la operadora con la suya.
     *
     * Solo se memoriza un conector YA configurado. Un conector «sin configurar» (p. ej. resuelto
     * antes de que la organización conectara su cuenta) NO se cachea: así, si la cuenta se conecta
     * durante la vida de esta instancia (reúso bajo Octane, o varias llamadas en la misma petición),
     * la siguiente lectura lo vuelve a resolver y refleja el estado real en vez de uno negativo viejo.
     */
    private function gateway(): CardGatewayConnector
    {
        $org = (string) $this->organization->id();
        if (isset($this->gatewayByOrg[$org]) && $this->gatewayByOrg[$org]->isConfigured()) {
            return $this->gatewayByOrg[$org];
        }

        return $this->gatewayByOrg[$org] = $this->gateways->forOrganization($this->organization->id());
    }

    public function enabled(): bool
    {
        // El ajuste billing.card_gateway.provider, si se definió, debe ser mercado_pago (vacío = lo decide el driver de config).
        $provider = $this->settings->get('billing.card_gateway.provider');

        return config('hub.billing.card_gateway.driver') === 'mercadopago' && in_array($provider, [null, '', 'mercado_pago'], true)
            && $this->gateway()->isConfigured() && $this->method() !== null;
    }

    /** Medio card_gateway del portal (la fila la crea BillingSeeder; el driver configurado lo habilita). */
    public function method(): ?PaymentMethod
    {
        if ($this->method === false) {
            $this->method = PaymentMethod::query()->where('kind', 'card_gateway')->where('available_in_portal', true)->orderBy('code')->first();
        }

        return $this->method;
    }

    /** @return list<string> */
    public function currencies(): array
    {
        $allowed = (array) ($this->settings->get('billing.card_gateway.currencies', ['PEN', 'USD']) ?? ['PEN', 'USD']);

        return array_values(array_intersect($this->gateway()->currencies(), array_map('strval', $allowed)));
    }

    public function availableFor(Invoice $invoice): bool
    {
        return in_array($invoice->status, PaymentService::OPEN_STATUSES, true) && $invoice->balance_minor > 0
            && $this->enabled() && in_array(trim((string) $invoice->currency), $this->currencies(), true);
    }

    /** Recargo trasladado al cliente: solo si pass_to_customer es true (null o false → sin comisión). */
    public function surcharge(int $balance, string $currency): int
    {
        if ($this->settings->get('billing.card_gateway.pass_to_customer') !== true) {
            return 0;
        }
        $percent = (float) ($this->settings->get('billing.card_gateway.fee_percent') ?? 0);
        $fixed = (array) ($this->settings->get('billing.card_gateway.fee_fixed') ?? []);
        $fixedMinor = ($fixed['currency'] ?? null) === $currency ? (int) ($fixed['amount_minor'] ?? 0) : 0;

        return max(0, (int) ceil($balance * $percent / 100) + $fixedMinor);
    }

    /**
     * Un solo intento vivo por comprobante y cliente: con la factura bloqueada,
     * si ya hay un intento `created` vigente por el mismo importe se devuelve su
     * enlace (dos pestañas o un reintento no cobran dos veces); si cambió el
     * importe, el anterior se cancela antes de crear otro.
     */
    public function start(Invoice $invoice, string $customerId, string $idempotencyKey, ?string $payerEmail = null, ?string $returnUrl = null): array
    {
        if (! $this->enabled()) {
            throw new ProblemException(409, 'card_payment_unavailable', 'El pago con tarjeta no está disponible en este momento.');
        }

        return $this->startBatch([$invoice], $customerId, $idempotencyKey, $payerEmail, $returnUrl);
    }

    /**
     * Un solo checkout para VARIAS facturas (misma moneda, sin duplicados). El importe es la
     * suma de sus saldos (más un único recargo sobre el total); no hay conversión de moneda:
     * monedas mezcladas → 422 mixed_currencies. Con una sola factura equivale a start().
     *
     * @param  list<Invoice>  $invoices
     * @return array{checkout: PaymentCheckout, redirect_url: string}
     */
    public function startBatch(array $invoices, string $customerId, string $idempotencyKey, ?string $payerEmail = null, ?string $returnUrl = null): array
    {
        if (! $this->enabled()) {
            throw new ProblemException(409, 'card_payment_unavailable', 'El pago con tarjeta no está disponible en este momento.');
        }
        $ids = array_values(array_map(static fn (Invoice $i): string => (string) $i->id, $invoices));
        if ($ids === [] || count(array_unique($ids)) !== count($ids)) {
            throw new ProblemException(422, 'invalid_invoice_selection', 'La selección de comprobantes no es válida.');
        }
        sort($ids); // orden estable: bloqueo sin interbloqueos y referencia determinista

        return DB::transaction(function () use ($ids, $customerId, $idempotencyKey, $payerEmail, $returnUrl): array {
            $locked = Invoice::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if ($locked->count() !== count($ids) || $locked->contains(fn (Invoice $i): bool => (string) $i->customer_id !== $customerId)) {
                throw ProblemException::notFound();
            }

            return $this->startLocked($locked->all(), $customerId, $idempotencyKey, $payerEmail, $returnUrl);
        });
    }

    /** @param list<Invoice> $invoices ya bloqueadas, ordenadas por id */
    private function startLocked(array $invoices, string $customerId, string $idempotencyKey, ?string $payerEmail, ?string $returnOverride = null): array
    {
        $invoice = $invoices[0];
        $ids = array_map(static fn (Invoice $i): string => (string) $i->id, $invoices);
        foreach ($invoices as $i) {
            if ($i->awaitsOnlinePayment()) {
                $this->invoices->activeSeries($i); // no se cobra lo que luego no se podría emitir
            } elseif (! in_array($i->status, PaymentService::OPEN_STATUSES, true)) {
                throw new ProblemException(409, 'invoice_not_payable', 'El comprobante no tiene saldo pendiente.', ['invoice_id' => $i->id]);
            }
            if (self::due($i) < 1) {
                throw new ProblemException(409, 'invoice_not_payable', 'El comprobante no tiene saldo pendiente.', ['invoice_id' => $i->id]);
            }
        }
        $currency = trim((string) $invoice->currency);
        foreach ($invoices as $i) {
            if (trim((string) $i->currency) !== $currency) {
                throw new ProblemException(422, 'mixed_currencies', 'Solo puede pagar juntos comprobantes de la misma moneda.');
            }
        }
        if (! in_array($currency, $this->currencies(), true)) {
            throw new ProblemException(422, 'currency_not_supported', "La cuenta de Mercado Pago no cobra en {$currency}. Pague por transferencia o consulte a finanzas.", ['currency' => $currency]);
        }
        $balance = array_sum(array_map(self::due(...), $invoices));
        $surcharge = $this->surcharge($balance, $currency);
        $amount = $balance + $surcharge;
        $open = PaymentCheckout::query()->where('customer_id', $customerId)->where('status', 'created')->whereNull('external_transaction_id')
            ->where('expires_at', '>', now()->addMinutes(5))->whereNotNull('external_session_id')
            ->orderByDesc('created_at')->get()
            ->filter(function (PaymentCheckout $c) use ($ids): bool {
                $theirs = array_map('strval', $c->invoice_ids ?? []);
                sort($theirs);

                return $theirs === $ids;
            });
        foreach ($open as $previous) {
            if ($previous->amount_minor === $amount && trim((string) $previous->currency) === $currency) {
                $url = $this->gateway()->checkoutUrl((string) $previous->external_session_id);
                if ($url !== null) {
                    $this->audit->record('payment_checkout.reused', 'payment_checkout', $previous->id, null, null, ['invoice_id' => $invoice->id], $customerId);

                    return ['checkout' => $previous, 'redirect_url' => $url];
                }
            }
            $previous->forceFill(['status' => 'cancelled'])->save();
            $this->audit->record('payment_checkout.superseded', 'payment_checkout', $previous->id, ['status' => 'created'], ['status' => 'cancelled'], ['invoice_id' => $invoice->id], $customerId);
        }
        $minutes = $this->settings->get('billing.card_gateway.checkout_expiry_minutes') ?? config('hub.billing.card_gateway.checkout_expiry_minutes', 60);
        $checkout = new PaymentCheckout;
        $checkout->forceFill([
            'customer_id' => $customerId, 'payment_method_id' => $this->method()->id, 'invoice_ids' => $ids,
            'amount_minor' => $amount, 'surcharge_minor' => $surcharge, 'currency' => $currency,
            'status' => 'created', 'expires_at' => now()->addMinutes(max(5, (int) $minutes)),
        ])->save();
        // Por defecto se vuelve al PORTAL del cliente (pago de facturas desde el portal).
        // El checkout de autoservicio pasa su propia URL (p. ej. /gracias de la web) porque
        // el comprador aún no tiene portal; la confirmación del pago la hace el webhook.
        $returnUrl = ($returnOverride !== null && $returnOverride !== '')
            ? $returnOverride
            : rtrim((string) config('hub.billing.card_gateway.portal_url'), '/').'/?card_return='.$checkout->id;
        try {
            $title = $invoice->awaitsOnlinePayment() ? 'Compra en línea' : (count($invoices) === 1
                ? 'Comprobante '.($invoice->fullNumber() ?? $invoice->id)
                : 'Comprobantes '.implode(', ', array_map(static fn (Invoice $i): string => (string) ($i->fullNumber() ?? $i->id), $invoices)));
            $session = $this->gateway()->createCheckout($checkout->id, $ids, $checkout->amount_minor, $currency, $idempotencyKey, [
                'title' => $title, 'external_reference' => $checkout->externalReference(),
                'return_url' => $returnUrl, 'expires_at' => $checkout->expires_at, 'payer_email' => $payerEmail,
            ]);
        } catch (\Throwable $e) {
            $checkout->forceFill(['status' => 'cancelled'])->save();
            throw $e;
        }
        $checkout->forceFill(['external_session_id' => $session['session_id']])->save();
        $this->audit->record('payment_checkout.created', 'payment_checkout', $checkout->id, null,
            $checkout->only(['invoice_ids', 'amount_minor', 'surcharge_minor', 'currency', 'status', 'external_session_id', 'expires_at']),
            ['provider' => 'mercadopago', 'sandbox' => $this->gateway()->sandbox()], $customerId);

        return ['checkout' => $checkout, 'redirect_url' => $session['redirect_url']];
    }

    /**
     * Consulta el pago en la pasarela y lo refleja. $customerId (portal) limita a
     * intentos propios: lo ajeno o desconocido → 404. Sin cliente (webhook):
     * referencia ajena → null (se ignora).
     */
    public function confirm(string $gatewayPaymentId, ?string $customerId, string $source, ?string $expectedCheckoutId = null): ?PaymentCheckout
    {
        try {
            $tx = $this->gateway()->getTransaction($gatewayPaymentId);
        } catch (ProblemException $e) {
            if ($customerId !== null && $e->problemCode === 'gateway_payment_not_found') {
                // Desde el portal, "no existe en MP" y "no es suyo" responden igual: sin oráculo de pagos del comercio.
                throw ProblemException::notFound();
            }
            throw $e;
        }
        $ref = PaymentCheckout::parseReference($tx['external_reference']);
        $foreign = static function () use ($customerId): ?PaymentCheckout {
            if ($customerId !== null) {
                throw ProblemException::notFound();
            }

            return null;
        };
        if ($ref === null || ($expectedCheckoutId !== null && $ref[1] !== $expectedCheckoutId)) {
            $this->audit->record('payment_checkout.unmatched', 'payment_checkout', $expectedCheckoutId, null, null,
                ['source' => $source, 'gateway_payment_id' => $tx['external_id'], 'external_reference' => mb_substr((string) $tx['external_reference'], 0, 120)]);

            return $foreign();
        }

        return DB::transaction(function () use ($tx, $ref, $customerId, $source, $foreign): ?PaymentCheckout {
            $checkout = PaymentCheckout::query()->lockForUpdate()->find($ref[1]);
            if ($checkout === null || ($customerId !== null && $checkout->customer_id !== $customerId) || array_map('strval', $checkout->invoice_ids ?? []) !== $ref[2]) {
                return $foreign();
            }
            if ($checkout->status === 'approved') {
                // Una preferencia de Checkout Pro admite más de un pago: un segundo pago aprobado distinto queda auditado para revisión/reembolso manual.
                if ($tx['status'] === 'approved' && (string) $tx['external_id'] !== (string) $checkout->external_transaction_id) {
                    $this->audit->record('payment_checkout.duplicate', 'payment_checkout', $checkout->id, null, null,
                        ['source' => $source, 'gateway_payment_id' => $tx['external_id'], 'amount_minor' => $tx['amount_minor'], 'currency' => $tx['currency']], $checkout->customer_id);
                }

                return $checkout; // ya registrado: retorno + webhook o reintentos
            }
            $before = $checkout->only(['status', 'external_transaction_id', 'decline_reason', 'payment_id']);
            $mp = (string) $tx['external_id'];
            $meta = ['source' => $source, 'gateway_payment_id' => $mp, 'gateway_status' => $tx['raw_status'], 'status_detail' => $tx['status_detail']];

            if ($tx['status'] === 'approved') {
                if ($tx['amount_minor'] !== $checkout->amount_minor || $tx['currency'] !== trim((string) $checkout->currency)) {
                    $checkout->forceFill(['status' => 'declined', 'external_transaction_id' => $mp,
                        'decline_reason' => "amount_mismatch: MP {$tx['amount_minor']} {$tx['currency']} ≠ {$checkout->amount_minor} {$checkout->currency}; revisión manual"])->save();
                    $this->audit->record('payment_checkout.mismatch', 'payment_checkout', $checkout->id, $before, $checkout->only(array_keys($before)), $meta + ['amount_minor' => $tx['amount_minor'], 'currency' => $tx['currency']], $checkout->customer_id);

                    return $checkout;
                }
                // Reparto (1 o N comprobantes): el pago ya se verificó por el TOTAL exacto del intento
                // (importe y moneda), así que se aplica a cada comprobante hasta su saldo actual, en el
                // orden del intento. Si alguno ya no está abierto o bajó su saldo, lo que sobra NO se
                // reasigna a otros: queda sin aplicar, anotado y auditado para revisión/reembolso.
                $remaining = $checkout->amount_minor - $checkout->surcharge_minor;
                $allocations = [];
                $invoices = Invoice::query()->whereIn('id', $ref[2])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                foreach ($ref[2] as $invoiceId) {
                    $invoice = $invoices->get($invoiceId);
                    if ($invoice?->awaitsOnlinePayment()) {
                        $invoice = $this->issuePaid($invoice, $meta);
                    }
                    $share = $invoice !== null && in_array($invoice->status, PaymentService::OPEN_STATUSES, true)
                        ? min($remaining, $invoice->balance_minor) : 0;
                    if ($share > 0) {
                        $allocations[] = ['invoice_id' => $invoiceId, 'amount_minor' => $share];
                        $remaining -= $share;
                    }
                }
                $applicable = array_sum(array_column($allocations, 'amount_minor'));
                $unapplied = $checkout->amount_minor - $checkout->surcharge_minor - $applicable;
                $payment = $this->payments->recordGatewayPayment(
                    PaymentMethod::query()->findOrFail($checkout->payment_method_id), $checkout->customer_id, $tx['amount_minor'], $tx['currency'], $mp, $tx['fee_minor'],
                    $allocations,
                    'Mercado Pago '.$mp.($checkout->surcharge_minor > 0 ? " (incluye recargo {$checkout->surcharge_minor})" : '')
                        .($unapplied > 0 ? " · REVISAR: {$unapplied} sin aplicar (el comprobante ya no tenía ese saldo); evaluar reembolso" : ''),
                );
                if ($unapplied > 0) {
                    // RN-BIL-059: lo que no cuadra se avisa a finanzas; mientras no haya canal, queda auditado y en la nota del pago.
                    $this->audit->record('payment_checkout.unapplied', 'payment_checkout', $checkout->id, null, null,
                        $meta + ['payment_id' => $payment->id, 'unapplied_minor' => $unapplied, 'invoice_id' => $ref[0]], $checkout->customer_id);
                }
                $checkout->forceFill(['status' => 'approved', 'external_transaction_id' => $mp, 'payment_id' => $payment->id, 'decline_reason' => null, 'completed_at' => now()])->save();
            } elseif ($tx['status'] === 'declined') {
                $checkout->forceFill(['status' => 'declined', 'external_transaction_id' => $mp, 'decline_reason' => mb_substr($tx['raw_status'].': '.($tx['status_detail'] ?? ''), 0, 200), 'completed_at' => now()])->save();
            } elseif ($tx['status'] === 'pending') {
                $checkout->forceFill(['status' => 'created', 'external_transaction_id' => $mp, 'decline_reason' => null])->save();
            } else {
                $this->audit->record('payment_checkout.ignored', 'payment_checkout', $checkout->id, null, null, $meta, $checkout->customer_id);

                return $checkout;
            }
            $this->audit->record('payment_checkout.'.$checkout->outcome(), 'payment_checkout', $checkout->id, $before, $checkout->only(array_keys($before)), $meta, $checkout->customer_id);

            return $checkout;
        });
    }

    /** Lo que falta cobrar: un borrador de compra en línea aún no tiene saldo, se cobra su total. */
    private static function due(Invoice $invoice): int
    {
        return $invoice->awaitsOnlinePayment() ? (int) $invoice->total_minor : (int) $invoice->balance_minor;
    }

    /**
     * Emite la compra en línea en la misma transacción que registra su pago (RN-BIL-074). Si no se
     * puede (p. ej. desactivaron la serie), el cobro se registra igual y se avisa a Finanzas:
     * ReviewOnlineDrafts lo vuelve a intentar.
     *
     * @param  array<string, mixed>  $meta
     */
    private function issuePaid(Invoice $invoice, array $meta): Invoice
    {
        try {
            return $this->invoices->issue($invoice, null);
        } catch (ProblemException $e) {
            report($e);
            $this->audit->record('invoice.issue_on_payment_failed', 'invoice', $invoice->id, null, null, $meta + ['code' => $e->problemCode], $invoice->customer_id);
            $org = (string) $invoice->organization_id;
            $id = (string) $invoice->id;
            $reason = $e->getMessage();
            DB::afterCommit(static fn () => rescue(static fn () => app(UserNotifier::class)->toPermission($org, 'billing.invoice.issue', 'invoice.issue_failed',
                'Compra pagada sin comprobante', $reason.' Corríjalo: se emitirá solo en unos minutos.', '#facturas/'.$id)));

            return $invoice;
        }
    }

    /**
     * Busca en la pasarela un pago de este intento cuyo aviso no llegó y lo refleja.
     * Si la pasarela no responde, lanza: quien llama no debe dar la compra por abandonada.
     */
    public function recheck(PaymentCheckout $checkout): void
    {
        $id = $checkout->external_transaction_id ?? $this->gateway()->findTransaction($checkout->externalReference());
        if ($id !== null) {
            $this->confirm((string) $id, null, 'review', (string) $checkout->id);
        }
    }

    /** Texto en español del motivo de rechazo de Mercado Pago (status_detail). */
    public static function declineMessage(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }
        if (str_starts_with($reason, 'amount_mismatch')) {
            return 'No pudimos confirmar el pago automáticamente. Finanzas lo revisará; no vuelva a pagar.';
        }
        $detail = trim((string) substr($reason, (int) strpos($reason, ':') + 1));

        return match ($detail) {
            'cc_rejected_insufficient_amount' => 'Fondos insuficientes.',
            'cc_rejected_bad_filled_security_code' => 'Código de seguridad incorrecto.',
            'cc_rejected_bad_filled_date' => 'Fecha de vencimiento incorrecta.',
            'cc_rejected_bad_filled_card_number', 'cc_rejected_bad_filled_other' => 'Revise los datos de la tarjeta.',
            'cc_rejected_call_for_authorize' => 'Debe autorizar el pago con su banco.',
            'cc_rejected_card_disabled' => 'La tarjeta no está activa.',
            'cc_rejected_duplicated_payment' => 'Ya hizo un pago por ese importe.',
            'cc_rejected_high_risk', 'rejected_high_risk' => 'El pago fue rechazado por seguridad.',
            'expired' => 'El pago venció.',
            default => 'El pago fue rechazado. Pruebe con otra tarjeta u otro medio.',
        };
    }
}
