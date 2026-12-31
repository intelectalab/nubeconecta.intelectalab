<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Orders\Contracts\CheckoutPayments;
use App\Modules\Orders\Models\CheckoutSession;
use App\Modules\Orders\Services\OrderTotals;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cobro de una compra en línea confirmada (M-ORD, Tramo 3b): implementa el contrato
 * {@see CheckoutPayments} desde el módulo que ya orquesta la venta en línea. Arma el borrador de
 * factura con el total CONGELADO de la sesión (líneas del `snapshot`, no del catálogo: lo mostrado
 * es lo que se cobra), lo marca como autoservicio con una referencia a la sesión
 * (`custom.checkout_session_id`) y arranca el pago con tarjeta. Al pagarse, el mismo listener de
 * autoservicio ({@see FulfillSelfServiceCheckout}) crea el pedido y los servicios, atiende el
 * dominio como tarea asistida y cierra la sesión. Idempotente: reusa el borrador impago de la sesión.
 */
final class CheckoutSessionPayments implements CheckoutPayments
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly CardPaymentService $cards,
    ) {}

    public function enabled(): bool
    {
        return $this->cards->enabled();
    }

    public function start(CheckoutSession $session, ?string $idempotencyKey, ?string $returnUrl = null): array
    {
        if (! $this->cards->enabled()) {
            throw new ProblemException(503, 'card_gateway_disabled', 'El pago con tarjeta no está disponible por ahora.');
        }
        if (! in_array($session->status, ['open', 'awaiting_payment'], true)) {
            // manual_review necesita aprobación del personal; el resto ya no admite pago.
            throw new ProblemException(409, 'checkout_not_payable', 'Esta compra no está lista para pagar.');
        }
        if ($session->email_verified_at === null) {
            throw new ProblemException(409, 'email_verification_required', 'Verifica tu correo antes de pagar.');
        }

        $customerId = (string) $session->customer_id;
        $brandId = (string) $session->brand_id;
        $currency = trim((string) $session->currency);
        $snapshot = (array) $session->snapshot;

        // Reusa un borrador impago de ESTA sesión (doble clic, "atrás", reintento tras abandonar el pago):
        // no se emite otro comprobante ni se recuenta el cupón.
        $invoice = Invoice::query()
            ->where('customer_id', $customerId)
            ->whereIn('status', ['draft', 'issued', 'partially_paid', 'overdue'])
            ->whereRaw("custom->>'checkout_session_id' = ?", [(string) $session->id])
            ->orderByDesc('created_at')
            ->first();

        if ($invoice === null) {
            [$lines, $custom] = $this->buildDraft($session, $snapshot, $currency);
            $invoice = $this->invoices->draftForCheckout($customerId, $brandId, $currency, $lines, $custom);
            $this->reserveCoupon($snapshot);
        }

        $payerEmail = DB::table('customers')->where('id', $customerId)->value('email');
        $result = $this->cards->start(
            $invoice,
            $customerId,
            ($idempotencyKey !== null && trim($idempotencyKey) !== '') ? trim($idempotencyKey) : Str::uuid()->toString(),
            $payerEmail !== null ? (string) $payerEmail : null,
            $returnUrl,
        );

        // La compra pasa a "esperando pago" (el CHECK del esquema exige el correo verificado, ya comprobado).
        if ($session->status !== 'awaiting_payment') {
            $session->forceFill(['status' => 'awaiting_payment', 'payment_method_id' => $this->cards->method()?->id])->save();
        }

        return [
            'redirect_url' => isset($result['redirect_url']) ? (string) $result['redirect_url'] : null,
            'amount_minor' => (int) $invoice->total_minor,
            'currency' => $currency,
        ];
    }

    /**
     * Líneas de factura y `custom` a partir del snapshot congelado. El descuento del cupón se
     * aplica a la línea del plan principal (así el total facturado = total congelado de la sesión).
     *
     * @param  array<string, mixed>  $snapshot
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>}
     */
    private function buildDraft(CheckoutSession $session, array $snapshot, string $currency): array
    {
        $items = array_values((array) ($snapshot['items'] ?? []));
        $plans = array_values(array_filter($items, static fn (array $i): bool => ($i['plan_id'] ?? null) !== null && ($i['domain_action'] ?? null) === null));
        $domains = array_values(array_filter($items, static fn (array $i): bool => ($i['domain_action'] ?? null) !== null));
        if ($plans === []) {
            throw new ProblemException(409, 'checkout_not_payable', 'La compra no tiene un plan que cobrar.');
        }

        // Plan principal: el primero sin padre; si todos tienen padre, el primero.
        $primaryIndex = 0;
        foreach ($plans as $k => $plan) {
            if (($plan['parent_item_id'] ?? null) === null) {
                $primaryIndex = $k;
                break;
            }
        }
        $primary = $plans[$primaryIndex];
        $discount = max(0, (int) ($snapshot['discount_minor'] ?? 0));

        $lines = [];
        foreach ($plans as $k => $plan) {
            $amount = OrderTotals::lineAmount((string) $plan['quantity'], (int) $plan['unit_price_minor']);
            if ($k === $primaryIndex) {
                $amount = max(1, $amount - $discount); // el cupón rebaja solo el primer periodo del plan principal
            }
            $lines[] = [
                'kind' => 'service', 'service_id' => null, 'subscription_id' => null, 'product_id' => (string) $plan['product_id'],
                'description' => 'Compra en línea · primer periodo'.($k === $primaryIndex && $discount > 0 ? ' · cupón' : ''),
                'period_start' => now()->toDateString(), 'period_end' => null,
                'quantity' => (string) $plan['quantity'], 'unit_price_minor' => (int) $plan['unit_price_minor'],
                'amount_minor' => $amount, 'taxed' => true,
            ];
        }

        // Dominios: una línea por cada uno que se cobra, y la lista completa (nombre/acción/años) para
        // que el cumplimiento registre/traslade TODOS, no solo el primero.
        $domainName = null;
        $domainList = [];
        foreach ($domains as $domain) {
            $action = (string) ($domain['domain_action'] ?? '');
            $name = isset($domain['domain_name']) ? (string) $domain['domain_name'] : null;
            $years = (int) (($domain['config']['years'] ?? 1) ?: 1);
            $net = (int) ($domain['unit_price_minor'] ?? 0);
            if ($name !== null && in_array($action, ['register', 'transfer'], true)) {
                // 'existing' (dominio propio del cliente) no se registra ni se cobra: fuera de la lista.
                $domainName ??= $name;
                $domainList[] = ['name' => $name, 'action' => $action, 'years' => max(1, $years), 'paid_minor' => $net];
            }
            if ($net <= 0) {
                continue; // dominio propio del cliente ('existing'): sin cargo
            }
            $lines[] = [
                'kind' => 'one_time', 'service_id' => null, 'subscription_id' => null, 'product_id' => (string) $domain['product_id'],
                'description' => 'Dominio '.$domain['domain_name'].' ('.($action === 'transfer' ? 'traslado' : 'registro').')',
                'period_start' => null, 'period_end' => null,
                'quantity' => '1', 'unit_price_minor' => $net, 'amount_minor' => $net, 'taxed' => true,
            ];
        }

        // Planes a cumplir: el plan_id EXACTO de cada línea (no el producto re-resuelto por ciclo), con
        // el principal primero, para que todo lo cobrado se entregue con su plan tal cual.
        // `line_configs` lleva la CONFIGURACIÓN que el comprador eligió en cada línea (p. ej. de un VPS:
        // SO, ubicación, disco, RAM/CPU y extras) para que llegue al servicio y a la tarea de activación
        // (si no, el personal no sabría qué aprovisionar). Mapa por plan_id (orden irrelevante).
        $planLines = [(string) $primary['plan_id']];
        $addons = [];
        $lineConfigs = [];
        $primaryCfg = $this->cleanLineConfig($primary['config'] ?? []);
        if ($primaryCfg !== []) {
            $lineConfigs[(string) $primary['plan_id']] = $primaryCfg;
        }
        foreach ($plans as $k => $plan) {
            if ($k !== $primaryIndex) {
                $planLines[] = (string) $plan['plan_id'];
                $addons[] = (string) $plan['product_id']; // compat: cumplimiento antiguo por producto
                $cfg = $this->cleanLineConfig($plan['config'] ?? []);
                if ($cfg !== []) {
                    $lineConfigs[(string) $plan['plan_id']] = $cfg;
                }
            }
        }

        $coupon = $snapshot['coupon_id'] ?? null;
        $custom = [
            'origin' => 'self_service_checkout', 'self_service' => true,
            'plan_id' => (string) $primary['plan_id'], 'plan_lines' => $planLines, 'addons' => $addons,
            'domain' => $domainName !== null ? (string) $domainName : null,
            'domains' => $domainList,
            'checkout_session_id' => (string) $session->id,
            'coupon_code' => $coupon !== null ? (string) $this->couponCode((string) $coupon) : null,
            'coupon_discount_minor' => $discount ?: null,
            'cart_id' => (string) ($snapshot['cart_id'] ?? ''),
        ];
        if ($lineConfigs !== []) {
            $custom['line_configs'] = $lineConfigs;
        }

        return [$lines, $custom];
    }

    /**
     * Deja del `config` del ítem del carrito solo las claves de configuración del servicio (las que el
     * personal o el aprovisionador necesitan), descartando lo auxiliar del carrito (p. ej. `years` del
     * dominio). Todo a texto, saneado para guardarse en `invoices.custom`.
     *
     * @return array<string, mixed>
     */
    private function cleanLineConfig(mixed $config): array
    {
        $config = (array) $config;
        $out = [];
        foreach (['os', 'location', 'location_code', 'disk_type', 'ram_upgrade', 'cpu_upgrade', 'extras', 'assisted'] as $key) {
            if (array_key_exists($key, $config) && $config[$key] !== null && $config[$key] !== '') {
                $out[$key] = is_scalar($config[$key]) ? (string) $config[$key] : $config[$key];
            }
        }

        return $out;
    }

    /** Reserva el uso del cupón del snapshot de forma atómica (si lo hay y descuenta). */
    private function reserveCoupon(array $snapshot): void
    {
        $couponId = $snapshot['coupon_id'] ?? null;
        if ($couponId === null || (int) ($snapshot['discount_minor'] ?? 0) <= 0) {
            return;
        }
        DB::table('coupons')->where('id', (string) $couponId)
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses'))
            ->update(['uses_count' => DB::raw('uses_count + 1'), 'updated_at' => now()]);
    }

    private function couponCode(string $couponId): ?string
    {
        $code = DB::table('coupons')->where('id', $couponId)->value('code');

        return $code !== null ? (string) $code : null;
    }
}
