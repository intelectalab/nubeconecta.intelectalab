<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Services\Support\Cycle;
use App\Modules\WebConnector\Models\WpSite;
use App\Shared\Http\Problem\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compra directa desde la web comercial (checkout de autoservicio, sin formulario
 * de cotización). Crea/encuentra el cliente, emite una factura por el PRIMER
 * periodo del plan (promo si existe, IGV incluido) y arranca el pago con Mercado
 * Pago (Checkout Pro). El aprovisionamiento es MANUAL: al pagarse la factura, un
 * listener crea el usuario del cliente (dispara su invitación) y avisa al admin.
 */
final class CheckoutService
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly CardPaymentService $cards,
        private readonly CustomerService $customers,
    ) {}

    /**
     * @param  array<string, mixed>  $in  plan_id, name, email, doc_type, doc_number, domain, currency?, idempotency_key?
     * @return array{redirect_url: ?string, invoice_number: ?string, amount_minor: int, currency: string}
     */
    public function purchase(WpSite $site, array $in): array
    {
        if (! $this->cards->enabled()) {
            throw new ProblemException(503, 'card_gateway_disabled', 'El pago con tarjeta no está disponible por ahora.');
        }
        $brandId = (string) $site->brand_id;
        $currency = (string) ($in['currency'] ?? 'PEN');
        if (! in_array($currency, ['PEN', 'USD'], true)) {
            $currency = 'PEN';
        }

        // 1) Plan vendible en línea para la marca del sitio (precio SIEMPRE del servidor).
        $plan = DB::table('plans as pl')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('product_listings as l', function ($j) use ($brandId) {
                $j->on('l.product_id', '=', 'p.id')->where('l.brand_id', '=', $brandId);
            })
            ->where('pl.id', (string) ($in['plan_id'] ?? ''))->where('pl.is_active', true)
            ->where('p.sellable_online', true)->where('l.sellable_online', true)
            ->first(['pl.id', 'pl.product_id', 'pl.cycle', 'pl.name', 'l.display_name']);
        if ($plan === null) {
            throw ProblemException::validation(['plan_id' => ['Este plan no está disponible para compra en línea.']]);
        }

        // 2) Precio vigente del primer periodo (promo si corresponde).
        $today = now()->toDateString();
        $price = DB::table('plan_prices')->where('plan_id', $plan->id)->where('currency', $currency)
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->first(['price_minor', 'promo_price_minor']);
        if ($price === null) {
            throw ProblemException::validation(['plan_id' => ["El plan no tiene precio configurado en {$currency}."]]);
        }
        $firstPeriod = ($price->promo_price_minor !== null && (int) $price->promo_price_minor < (int) $price->price_minor)
            ? (int) $price->promo_price_minor : (int) $price->price_minor;
        if ($firstPeriod < 1) {
            throw ProblemException::validation(['plan_id' => ['El plan no tiene un precio cobrable en línea.']]);
        }

        // 3) Cliente (reusa el existente por documento/correo; si no, lo crea).
        $customer = $this->findOrCreateCustomer($in, $currency, $brandId);

        // 4) Factura del primer periodo (IGV incluido), marcada como autoservicio.
        $recurring = Cycle::isRecurring($plan->cycle);
        $label = (string) ($plan->display_name ?: $plan->name);
        $lines = [[
            'kind' => $recurring ? 'service' : 'one_time',
            'service_id' => null, 'subscription_id' => null, 'product_id' => $plan->product_id,
            'description' => $recurring ? "{$label} · primer periodo" : $label,
            'period_start' => $recurring ? $today : null,
            'period_end' => $recurring ? CarbonImmutable::parse(Cycle::add($today, (string) $plan->cycle))->subDay()->toDateString() : null,
            'quantity' => '1', 'unit_price_minor' => $firstPeriod, 'amount_minor' => $firstPeriod, 'taxed' => true,
        ]];
        $invoice = $this->invoices->draftForCheckout($customer->id, $brandId, $currency, $lines, [
            'origin' => 'self_service_checkout', 'self_service' => true,
            'plan_id' => (string) $plan->id, 'domain' => isset($in['domain']) ? (string) $in['domain'] : null,
            'wp_site_id' => (string) $site->id,
        ]);
        $invoice = $this->invoices->issue($invoice, null);

        // 5) Arranca el pago con Mercado Pago (Checkout Pro) → URL de redirección.
        $session = $this->cards->start(
            $invoice, $customer->id,
            isset($in['idempotency_key']) ? (string) $in['idempotency_key'] : Str::uuid()->toString(),
            (string) $customer->email,
        );

        return [
            'redirect_url' => isset($session['redirect_url']) ? (string) $session['redirect_url'] : null,
            'invoice_number' => $invoice->fullNumber(),
            'amount_minor' => (int) $invoice->total_minor,
            'currency' => $currency,
        ];
    }

    /** @param  array<string, mixed>  $in */
    private function findOrCreateCustomer(array $in, string $currency, string $brandId): Customer
    {
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $docType = (string) ($in['doc_type'] ?? '');
        $docNumber = trim((string) ($in['doc_number'] ?? ''));

        $existing = Customer::query()
            ->when($docType !== '' && $docNumber !== '', fn ($q) => $q->where('tax_id_type', $docType)->where('tax_id', $docNumber))
            ->when(($docType === '' || $docNumber === '') && $email !== '', fn ($q) => $q->where('email', $email))
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        return $this->customers->create([
            'type' => $docType === 'ruc' ? 'company' : 'individual',
            'legal_name' => (string) ($in['name'] ?? $email),
            'tax_id_type' => $docType !== '' ? $docType : null,
            'tax_id' => $docNumber !== '' ? $docNumber : null,
            'country' => 'PE', 'currency' => $currency, 'email' => $email,
            'origin_brand_id' => $brandId, 'status' => 'active', 'confirm_duplicates' => true,
        ], ['origin' => 'self_service_checkout']);
    }
}
