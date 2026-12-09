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

        // 4b) Servicios extra (complementos): los obligatorios siempre, los opcionales si el
        // comprador los eligió. Precio SIEMPRE del servidor; el precio del cliente se ignora.
        $addonLines = $this->addonLines($plan, $brandId, $currency, $recurring, $today, (array) ($in['addons'] ?? []));
        foreach ($addonLines as $addon) {
            $lines[] = $addon['line'];
        }

        $invoice = $this->invoices->draftForCheckout($customer->id, $brandId, $currency, $lines, [
            'origin' => 'self_service_checkout', 'self_service' => true,
            'plan_id' => (string) $plan->id, 'domain' => isset($in['domain']) ? (string) $in['domain'] : null,
            'wp_site_id' => (string) $site->id,
            'addons' => array_values(array_map(static fn (array $a): string => $a['id'], $addonLines)),
        ]);
        $invoice = $this->invoices->issue($invoice, null);

        // 5) Arranca el pago con Mercado Pago (Checkout Pro) → URL de redirección.
        $session = $this->cards->start(
            $invoice, $customer->id,
            isset($in['idempotency_key']) ? (string) $in['idempotency_key'] : Str::uuid()->toString(),
            (string) $customer->email,
            $this->thanksUrl($site),
        );

        return [
            'redirect_url' => isset($session['redirect_url']) ? (string) $session['redirect_url'] : null,
            'invoice_number' => $invoice->fullNumber(),
            'amount_minor' => (int) $invoice->total_minor,
            'currency' => $currency,
        ];
    }

    /**
     * URL de retorno de Mercado Pago para el comprador de autoservicio: la página de
     * gracias de la web (thank_you_url del sitio, o base_url + /gracias). Solo https;
     * si no hay una válida, devuelve null y el pago vuelve al portal (comportamiento por
     * defecto). La confirmación del pago no depende de esta vuelta: la hace el webhook.
     */
    private function thanksUrl(WpSite $site): ?string
    {
        $url = trim((string) ($site->thank_you_url ?? ''));
        if ($url === '') {
            $base = rtrim(trim((string) ($site->base_url ?? '')), '/');
            $url = $base !== '' ? $base.'/gracias' : '';
        }

        return str_starts_with($url, 'https://') ? $url : null;
    }

    /**
     * Complementos vendibles en línea del plan, para MOSTRAR en el checkout (precio con
     * IGV incluido, igual que el plan). Devuelve [] si no hay. El precio es del servidor.
     *
     * @return list<array{addon_product_id: string, name: string, is_required: bool, price: array{currency: string, amount_minor: int, tax_included: bool}}>
     */
    public function addonsFor(WpSite $site, string $planId, string $currency): array
    {
        $currency = in_array($currency, ['PEN', 'USD'], true) ? $currency : 'PEN';
        $plan = DB::table('plans as pl')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('product_listings as l', fn ($j) => $j->on('l.product_id', '=', 'p.id')->where('l.brand_id', '=', (string) $site->brand_id))
            ->where('pl.id', $planId)->where('pl.is_active', true)
            ->where('p.sellable_online', true)->where('l.sellable_online', true)
            ->first(['pl.product_id', 'pl.cycle']);
        if ($plan === null) {
            return [];
        }
        $factor = $this->taxFactor((string) $site->organization_id);

        return array_map(fn (object $a): array => [
            'addon_product_id' => (string) $a->addon_product_id,
            'name' => (string) $a->name,
            'is_required' => (bool) $a->is_required,
            'price' => [
                'currency' => $currency,
                'amount_minor' => (int) round($a->net_minor * $factor),
                'tax_included' => $factor > 1.0,
            ],
        ], $this->addonCatalog((string) $site->brand_id, (string) $plan->product_id, $currency, (string) $plan->cycle));
    }

    /**
     * Líneas de factura de los complementos: los obligatorios siempre, más los opcionales
     * cuyo id llegó en $requested. Precio NETO del servidor con taxed=true (el IGV lo añade
     * la factura, igual que el plan).
     *
     * @param  list<mixed>  $requested
     * @return list<array{id: string, line: array<string, mixed>}>
     */
    private function addonLines(object $plan, string $brandId, string $currency, bool $recurring, string $today, array $requested): array
    {
        $wanted = [];
        foreach ($requested as $id) {
            if (is_string($id) && $id !== '') {
                $wanted[$id] = true;
            }
        }
        $periodEnd = $recurring ? CarbonImmutable::parse(Cycle::add($today, (string) $plan->cycle))->subDay()->toDateString() : null;
        $lines = [];
        foreach ($this->addonCatalog($brandId, (string) $plan->product_id, $currency, (string) $plan->cycle) as $addon) {
            if (! $addon->is_required && ! isset($wanted[(string) $addon->addon_product_id])) {
                continue;
            }
            $net = (int) $addon->net_minor;
            $lines[] = ['id' => (string) $addon->addon_product_id, 'line' => [
                'kind' => $recurring ? 'service' : 'one_time',
                'service_id' => null, 'subscription_id' => null, 'product_id' => (string) $addon->addon_product_id,
                'description' => $recurring ? "{$addon->name} · primer periodo" : (string) $addon->name,
                'period_start' => $recurring ? $today : null, 'period_end' => $periodEnd,
                'quantity' => '1', 'unit_price_minor' => $net, 'amount_minor' => $net, 'taxed' => true,
            ]];
        }

        return $lines;
    }

    /**
     * Complementos del producto vendibles en línea para la marca, con precio NETO del primer
     * periodo (promo si corresponde) en la moneda y el MISMO ciclo que el plan. Un complemento
     * sin plan/precio en ese ciclo+moneda queda fuera. Dedupe por producto (menor precio).
     *
     * @return list<object{addon_product_id: string, name: string, is_required: bool, net_minor: int}>
     */
    private function addonCatalog(string $brandId, string $mainProductId, string $currency, string $cycle): array
    {
        $today = now()->toDateString();
        $price = DB::table('plan_prices')->select('price_minor', 'promo_price_minor')
            ->whereColumn('plan_id', 'apl.id')->where('currency', $currency)
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->limit(1);

        $rows = DB::table('product_addons as pa')
            ->join('products as ap', 'ap.id', '=', 'pa.addon_product_id')
            ->join('product_listings as l', fn ($j) => $j->on('l.product_id', '=', 'ap.id')->where('l.brand_id', '=', $brandId)->whereNull('l.deleted_at'))
            ->join('plans as apl', fn ($j) => $j->on('apl.product_id', '=', 'ap.id')->where('apl.cycle', '=', $cycle)->where('apl.is_active', '=', true)->whereNull('apl.deleted_at'))
            ->joinLateral($price, 'pr')
            ->where('pa.product_id', $mainProductId)
            ->where('ap.is_active', true)->whereNull('ap.deleted_at')
            ->where('ap.sellable_online', true)->where('l.sellable_online', true)
            ->orderBy('pa.created_at')
            ->get(['pa.addon_product_id', 'pa.is_required', 'ap.name as product_name', 'l.display_name', 'pr.price_minor', 'pr.promo_price_minor']);

        $out = [];
        foreach ($rows as $r) {
            $id = (string) $r->addon_product_id;
            $net = ($r->promo_price_minor !== null && (int) $r->promo_price_minor < (int) $r->price_minor)
                ? (int) $r->promo_price_minor : (int) $r->price_minor;
            if ($net < 1) {
                continue;
            }
            $names = json_decode((string) $r->display_name, true);
            $name = is_array($names) ? ($names['es'] ?? (reset($names) ?: $r->product_name)) : $r->product_name;
            if (! isset($out[$id]) || $net < $out[$id]->net_minor) {
                $out[$id] = (object) ['addon_product_id' => $id, 'name' => (string) $name, 'is_required' => (bool) $r->is_required, 'net_minor' => $net];
            }
        }

        return array_values($out);
    }

    /** Factor de IGV vigente de la organización (1 + tasa/100); 1.0 si no hay tasa. */
    private function taxFactor(string $organizationId): float
    {
        $today = now()->toDateString();
        $rate = DB::table('tax_rates')->where('organization_id', $organizationId)->where('code', 'igv')
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->value('rate_percent');

        return $rate !== null ? 1.0 + ((float) $rate) / 100.0 : 1.0;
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
