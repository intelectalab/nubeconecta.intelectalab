<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Catalog\Models\VpsPlanSpec;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Orders\Services\OrderTotals;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Support\Cycle;
use App\Modules\WebConnector\Models\WpSite;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compra directa desde la web comercial (checkout de autoservicio, sin formulario
 * de cotización). Crea/encuentra el cliente, prepara en borrador la factura del PRIMER
 * periodo del plan (promo si existe, IGV incluido; se emite al pagarse, RN-BIL-074) y arranca el pago con Mercado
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
    public function purchase(WpSite $site, array $in, ?Customer $customer = null): array
    {
        if (! $this->cards->enabled()) {
            throw new ProblemException(503, 'card_gateway_disabled', 'El pago con tarjeta no está disponible por ahora.');
        }
        $brandId = (string) $site->brand_id;
        $today = now()->toDateString();

        // 1-2) Plan vendible en línea + precio NETO del primer periodo (precio SIEMPRE del servidor).
        [$plan, $currency, $firstPeriod] = $this->planAndFirstPeriod($site, $in);

        // 2b) Cupón (opcional): descuenta el primer periodo del plan. Validez y descuento
        // SIEMPRE del servidor; un código enviado pero inválido/vencido es error de validación.
        $coupon = $this->resolveCoupon($site, $plan, $currency, isset($in['coupon_code']) ? trim((string) $in['coupon_code']) : null);
        $firstDiscount = $coupon !== null ? $this->couponDiscountMinor($coupon, $firstPeriod) : 0;
        $firstNet = $firstPeriod - $firstDiscount;

        // 3) Cliente (reusa el existente por documento/correo; si no, lo crea).
        $buyer = $customer; // con sesión en el portal ya se sabe quién compra
        $customer ??= $this->findOrCreateCustomer($in, $currency, $brandId);

        // 4) Factura del primer periodo (IGV incluido), marcada como autoservicio.
        $recurring = Cycle::isRecurring($plan->cycle);
        $label = $this->localizedName($plan->display_name) ?: $this->localizedName($plan->name);
        $lines = [[
            'kind' => $recurring ? 'service' : 'one_time',
            'service_id' => null, 'subscription_id' => null, 'product_id' => $plan->product_id,
            'description' => ($recurring ? "{$label} · primer periodo" : $label).($firstDiscount > 0 ? " · cupón {$coupon->code}" : ''),
            'period_start' => $recurring ? $today : null,
            'period_end' => $recurring ? CarbonImmutable::parse(Cycle::add($today, (string) $plan->cycle))->subDay()->toDateString() : null,
            'quantity' => '1', 'unit_price_minor' => $firstNet, 'amount_minor' => $firstNet, 'taxed' => true,
        ]];

        // 4b) Servicios extra (complementos): los obligatorios siempre, los opcionales si el
        // comprador los eligió. Precio SIEMPRE del servidor; el precio del cliente se ignora.
        $addonLines = $this->addonLines($plan, $brandId, $currency, $recurring, $today, (array) ($in['addons'] ?? []));
        foreach ($addonLines as $addon) {
            $lines[] = $addon['line'];
        }

        $addonIds = array_values(array_map(static fn (array $a): string => $a['id'], $addonLines));

        // 4b-bis) VPS/servidor: el comprador elige sistema operativo (y región si se ofrece). El
        // precio SIEMPRE del servidor; el `os`/`region` elegidos se validan contra lo ofrecido y
        // viajan en la factura → pedido → servicio para que el aprovisionador cree la instancia.
        $vpsCustom = $this->validateVpsSelection($site, (string) $plan->id, $currency, $in);

        // 4c) Idempotencia: un reenvío del MISMO carrito (doble clic, botón "atrás", reintento
        // tras abandonar el pago) reusa la factura de autoservicio aún impaga en vez de emitir un
        // duplicado. Así el cliente no acumula varias facturas idénticas —ni recibe varios avisos
        // de cobranza por ellas (una factura por carrito dentro de una ventana de 24 h).
        $cartHash = self::cartHash($plan->id, $currency, $addonIds, $coupon?->code, $in, $vpsCustom);
        $invoice = Invoice::query()
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['draft', 'issued', 'partially_paid', 'overdue'])
            ->whereRaw("custom->>'origin' = 'self_service_checkout'")
            ->whereRaw("custom->>'cart_hash' = ?", [$cartHash])
            ->where('created_at', '>=', now()->subHours(24))
            ->orderByDesc('created_at')
            ->first();

        if ($invoice === null) {
            // 4d) Factura nueva del primer periodo (IGV incluido), marcada como autoservicio.
            $invoice = $this->invoices->draftForCheckout($customer->id, $brandId, $currency, $lines, [
                'origin' => 'self_service_checkout', 'self_service' => true,
                'plan_id' => (string) $plan->id, 'domain' => isset($in['domain']) ? (string) $in['domain'] : null,
                'wp_site_id' => $site->id,
                'addons' => $addonIds,
                'coupon_code' => $coupon?->code,
                'coupon_discount_minor' => $firstDiscount ?: null,
                'cart_hash' => $cartHash,
            ] + $vpsCustom);

            // Reserva el uso del cupón (si nadie paga, se libera al descartar el borrador), de forma atómica: el update
            // condicional (y el CHECK uses_count <= max_uses) evita pasarse del límite en carrera.
            // Solo al crear una factura NUEVA: un reenvío reusa la factura y no recuenta el cupón.
            if ($coupon !== null && $firstDiscount > 0) {
                DB::table('coupons')->where('id', $coupon->id)
                    ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses'))
                    ->update(['uses_count' => DB::raw('uses_count + 1'), 'updated_at' => now()]);
            }
        }

        // 5) Arranca el pago con Mercado Pago (Checkout Pro) → URL de redirección.
        $session = $this->cards->start(
            $invoice, $customer->id,
            isset($in['idempotency_key']) ? (string) $in['idempotency_key'] : Str::uuid()->toString(),
            $in['payer_email'] ?? $customer->email,
            $buyer === null ? $this->thanksUrl($site) : null,
        );

        return [
            'redirect_url' => isset($session['redirect_url']) ? (string) $session['redirect_url'] : null,
            'invoice_number' => $invoice->fullNumber(),
            'amount_minor' => (int) $invoice->total_minor,
            'currency' => $currency,
        ];
    }

    /**
     * Firma estable del carrito para deduplicar reenvíos del checkout: mismo plan, moneda,
     * complementos (orden indiferente), cupón y dominio producen el mismo hash.
     *
     * @param  list<string>  $addonIds
     * @param  array<string, mixed>  $in
     */
    /**
     * Nombre legible de un valor que puede venir como texto plano o como JSON i18n
     * ({"es": "...", "en": "..."}). Evita que el comprobante y el correo muestren el
     * objeto crudo. Prefiere español; si no, el primer idioma disponible.
     */
    private function localizedName(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if ($value[0] === '{') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return trim((string) ($decoded['es'] ?? (reset($decoded) ?: '')));
            }
        }

        return $value;
    }

    /** @param array<string, mixed> $vpsCustom */
    private static function cartHash(string|int $planId, string $currency, array $addonIds, ?string $couponCode, array $in, array $vpsCustom = []): string
    {
        $addons = $addonIds;
        sort($addons);

        return hash('sha256', (string) json_encode([
            'plan' => (string) $planId,
            'currency' => $currency,
            'addons' => array_values($addons),
            'coupon' => $couponCode !== null ? mb_strtoupper(trim($couponCode)) : null,
            'domain' => isset($in['domain']) ? mb_strtolower(trim((string) $in['domain'])) : null,
            // Un VPS con distinto SO o región es otro carrito (no deduplica con el anterior).
            'os' => $vpsCustom['os'] ?? null,
            'region' => $vpsCustom['region'] ?? null,
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Plan vendible en línea para la marca del sitio + precio NETO del primer periodo
     * (promo si corresponde) en la moneda pedida. Precio SIEMPRE del servidor; lanza
     * validación si el plan no está disponible o no tiene un precio cobrable.
     *
     * @param  array<string, mixed>  $in
     * @return array{0: object, 1: string, 2: int} [plan, currency, firstPeriodNetMinor]
     */
    private function planAndFirstPeriod(WpSite $site, array $in): array
    {
        $brandId = (string) $site->brand_id;
        $currency = (string) ($in['currency'] ?? 'PEN');
        if (! in_array($currency, ['PEN', 'USD'], true)) {
            $currency = 'PEN';
        }
        $today = now()->toDateString();

        // Mismo criterio que el catálogo público del sitio (WpPublicController): plan/producto/ficha
        // de la organización y marca del sitio, activos, no borrados y dentro de su ventana de
        // visibilidad. Así un plan oculto, inactivo o borrado NO se puede comprar por su UUID (P2).
        $plan = DB::table('plans as pl')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('product_listings as l', function ($j) use ($brandId) {
                $j->on('l.product_id', '=', 'p.id')->where('l.brand_id', '=', $brandId);
            })
            ->where('pl.id', (string) ($in['plan_id'] ?? ''))
            ->where('l.organization_id', $site->organization_id)
            ->whereNull('pl.deleted_at')->whereNull('p.deleted_at')->whereNull('l.deleted_at')
            ->where('pl.is_active', true)->where('p.is_active', true)
            ->where('p.sellable_online', true)->where('l.sellable_online', true)
            ->where(fn ($q) => $q->whereNull('p.brand_id')->orWhere('p.brand_id', $brandId))
            ->where(fn ($q) => $q->whereNull('l.visible_from')->orWhere('l.visible_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('l.visible_until')->orWhere('l.visible_until', '>', $today))
            ->first(['pl.id', 'pl.product_id', 'pl.cycle', 'pl.name', 'l.display_name']);
        if ($plan === null) {
            throw ProblemException::validation(['plan_id' => ['Este plan no está disponible para compra en línea.']]);
        }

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

        return [$plan, $currency, $firstPeriod];
    }

    /**
     * Previsualiza el descuento de un cupón para un plan, SIN crear ni cobrar nada: las
     * mismas reglas y aritmética que la compra, para que la web muestre el total real
     * antes de pagar. Un código inválido/vencido/fuera de alcance es error de validación.
     *
     * @param  array{plan_id?: mixed, currency?: mixed, coupon_code?: mixed}  $in
     * @return array{currency: string, original_minor: int, discount_minor: int, amount_minor: int, code: string}
     */
    public function previewCoupon(WpSite $site, array $in): array
    {
        [$plan, $currency, $firstPeriod] = $this->planAndFirstPeriod($site, $in);
        $code = isset($in['coupon_code']) ? trim((string) $in['coupon_code']) : '';
        if ($code === '') {
            throw ProblemException::validation(['coupon_code' => ['Ingresa un código de cupón.']]);
        }
        $coupon = $this->resolveCoupon($site, $plan, $currency, $code);
        \assert($coupon !== null); // resolveCoupon lanza 422 si no resuelve
        $discount = $this->couponDiscountMinor($coupon, $firstPeriod);
        $net = $firstPeriod - $discount;
        $rate = (string) ($this->taxRatePercent((string) $site->organization_id) ?? '0');

        return [
            'currency' => $currency,
            'original_minor' => $firstPeriod + OrderTotals::tax($firstPeriod, $rate),
            'discount_minor' => $discount,
            'amount_minor' => $net + OrderTotals::tax($net, $rate),
            'code' => (string) $coupon->code,
        ];
    }

    /**
     * Resuelve el cupón del código (si se envió) para este sitio/plan/moneda. Mismas
     * reglas que el bloque 'promocion': de la org del sitio, activo, dentro de
     * valid_from/valid_until, sin agotar max_uses, global o de la marca del sitio y
     * —si está acotado a un producto— del producto del plan. Un cupón 'fixed' debe
     * coincidir en moneda. Un código enviado pero inválido/vencido es error de validación.
     *
     * @param  object{id: string, product_id: string}  $plan
     */
    private function resolveCoupon(WpSite $site, object $plan, string $currency, ?string $code): ?object
    {
        if ($code === null || $code === '') {
            return null;
        }
        $today = CarbonImmutable::now()->toDateString();
        $coupon = DB::table('coupons')
            ->where('organization_id', $site->organization_id)
            ->whereRaw('lower(code) = lower(?)', [$code])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('brand_id')->orWhere('brand_id', $site->brand_id))
            ->where(fn ($q) => $q->whereNull('product_id')->orWhere('product_id', $plan->product_id))
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses'))
            ->where(fn ($q) => $q->whereNull('currency')->orWhere('currency', $currency))
            ->first(['id', 'code', 'discount_type', 'discount_percent', 'discount_minor', 'currency']);
        if ($coupon === null) {
            throw ProblemException::validation(['coupon_code' => ['El cupón no es válido o ya no está vigente.']]);
        }

        return $coupon;
    }

    /** Descuento en minor sobre el primer periodo, acotado a dejar al menos 1 cobrable. */
    private function couponDiscountMinor(object $coupon, int $firstPeriod): int
    {
        $raw = $coupon->discount_type === 'percent'
            ? (int) round($firstPeriod * (float) $coupon->discount_percent / 100)
            : (int) $coupon->discount_minor;

        return max(0, min($raw, $firstPeriod - 1));
    }

    /**
     * URL de retorno de Mercado Pago para el comprador de autoservicio: la página de
     * gracias de la web (thank_you_url del sitio, o base_url + /gracias). Solo https;
     * si no hay una válida, devuelve null y el pago vuelve al portal (comportamiento por
     * defecto). La confirmación del pago no depende de esta vuelta: la hace el webhook.
     */
    public function thanksUrl(WpSite $site): ?string
    {
        $url = trim((string) ($site->thank_you_url ?? ''));
        if ($url === '') {
            $base = rtrim(trim((string) ($site->base_url ?? '')), '/');
            // Una web a medida puede no tener página de gracias: vuelve a su inicio y el widget muestra el resultado.
            $url = $base === '' ? '' : ($site->kind === 'embed' ? $base.'/?hub_compra=1' : $base.'/gracias');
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
     * Opciones de un plan VPS/servidor para el configurador: specs del hardware, imágenes de SO
     * y regiones ofrecidas. is_vps=false si el plan no es VPS (el configurador no muestra esos
     * pasos). Las imágenes salen EN VIVO del proveedor de la organización (Contabo), en caché;
     * si no hay cuenta o la API falla, de la lista de respaldo en ajustes. Las regiones, de ajustes.
     *
     * @return array<string, mixed>
     */
    public function vpsOptionsFor(WpSite $site, string $planId, string $currency): array
    {
        $currency = in_array($currency, ['PEN', 'USD'], true) ? $currency : 'PEN';
        $spec = $this->vpsSpecForPlan($site, $planId);
        if ($spec === null) {
            return ['is_vps' => false];
        }
        $settings = app(SettingsReader::class);
        $osImages = $this->vpsOsImages($site, $spec);
        $regions = $this->normalizeOptions($settings->get('orders.online.vps.regions'));

        return [
            'is_vps' => true,
            'specs' => [
                'vcpu' => (int) $spec->vcpu, 'ram_mb' => (int) $spec->ram_mb, 'disk_gb' => (int) $spec->disk_gb,
                'transfer_gb' => (int) $spec->transfer_gb, 'cpu_model' => $spec->cpu_model, 'disk_type' => $spec->disk_type,
                'is_managed' => (bool) $spec->is_managed, 'location' => $spec->location,
            ],
            'os_images' => $osImages,
            'regions' => $regions,
            'requires_os' => $settings->bool('orders.online.vps.require_os', true) && $osImages !== [],
        ];
    }

    /** Ficha VPS del plan (solo si el producto es de categoría vps/dedicated_server); null si no es VPS. */
    private function vpsSpecForPlan(WpSite $site, string $planId): ?VpsPlanSpec
    {
        $productId = DB::table('plans as pl')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('product_categories as c', 'c.id', '=', 'p.category_id')
            ->where('pl.id', $planId)
            ->where('p.organization_id', $site->organization_id)
            ->whereIn('c.kind', ['vps', 'dedicated_server'])
            ->whereNull('pl.deleted_at')->whereNull('p.deleted_at')
            ->value('pl.product_id');
        if ($productId === null) {
            return null;
        }

        return VpsPlanSpec::query()->where('product_id', (string) $productId)->first();
    }

    /**
     * Imágenes de SO ofrecidas: en vivo del proveedor de la organización (en caché 6 h); si queda
     * vacío, la lista de respaldo en ajustes. Si la ficha del plan acota os_options (etiquetas), se
     * filtra a esas.
     *
     * @return list<array{id: string, label: string}>
     */
    private function vpsOsImages(WpSite $site, VpsPlanSpec $spec): array
    {
        $org = (string) $site->organization_id;
        $live = Cache::remember("vps:os_images:{$org}", now()->addHours(6), static function () use ($org): array {
            $gateway = app(OrgConnectorGateways::class)->vpsForOrg($org);
            $r = $gateway?->listImages();

            return (is_array($r) && ($r['ok'] ?? false) && is_array($r['images'] ?? null)) ? array_values($r['images']) : [];
        });
        if ($live === []) {
            $live = $this->normalizeOptions(app(SettingsReader::class)->get('orders.online.vps.os_images'));
        }
        $allowed = array_values(array_filter(array_map('strval', (array) ($spec->os_options ?? []))));
        if ($allowed !== []) {
            $allowedLower = array_map('mb_strtolower', $allowed);
            $live = array_values(array_filter($live, static fn (array $img): bool => in_array(mb_strtolower((string) $img['label']), $allowedLower, true)));
        }

        return array_values($live);
    }

    /**
     * Valida el SO/región elegidos contra lo ofrecido para un plan VPS y los devuelve para la
     * factura. [] si el plan no es VPS. 422 si falta el SO obligatorio o la opción no se ofrece.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>  os/region a guardar en invoice.custom
     */
    private function validateVpsSelection(WpSite $site, string $planId, string $currency, array $in): array
    {
        $vps = $this->vpsOptionsFor($site, $planId, $currency);
        if (! ($vps['is_vps'] ?? false)) {
            return [];
        }
        $out = [];
        $os = isset($in['os']) ? trim((string) $in['os']) : '';
        $offeredOs = array_map(static fn (array $i): string => (string) $i['id'], $vps['os_images']);
        if (($vps['requires_os'] ?? false) && $os === '') {
            throw ProblemException::validation(['os' => ['Elige un sistema operativo para tu VPS.']]);
        }
        if ($os !== '' && ! in_array($os, $offeredOs, true)) {
            throw ProblemException::validation(['os' => ['El sistema operativo elegido no está disponible.']]);
        }
        if ($os !== '') {
            $out['os'] = $os;
        }
        $region = isset($in['region']) ? trim((string) $in['region']) : '';
        $offeredRegions = array_map(static fn (array $i): string => (string) $i['id'], $vps['regions']);
        if ($region !== '' && $offeredRegions !== [] && ! in_array($region, $offeredRegions, true)) {
            throw ProblemException::validation(['region' => ['La región elegida no está disponible.']]);
        }
        if ($region !== '') {
            $out['region'] = $region;
        }

        return $out;
    }

    /**
     * Normaliza una lista de opciones {id,label} (de ajustes JSON) a una lista limpia.
     *
     * @return list<array{id: string, label: string}>
     */
    private function normalizeOptions(mixed $raw): array
    {
        $out = [];
        foreach ((array) $raw as $item) {
            $id = is_array($item) ? trim((string) ($item['id'] ?? '')) : '';
            if ($id === '') {
                continue;
            }
            $label = trim((string) ($item['label'] ?? '')) ?: $id;
            $out[] = ['id' => $id, 'label' => $label];
        }

        return $out;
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
        $rate = $this->taxRatePercent($organizationId);

        return $rate !== null ? 1.0 + ((float) $rate) / 100.0 : 1.0;
    }

    /** Tasa de IGV vigente de la organización (rate_percent como string), o null si no hay. */
    public function taxRatePercent(string $organizationId): ?string
    {
        $today = now()->toDateString();
        $rate = DB::table('tax_rates')->where('organization_id', $organizationId)->where('code', 'igv')
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->value('rate_percent');

        return $rate !== null ? (string) $rate : null;
    }

    /** @param  array<string, mixed>  $in */
    public function findOrCreateCustomer(array $in, string $currency, string $brandId): Customer
    {
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $docType = (string) ($in['doc_type'] ?? '');
        $docNumber = trim((string) ($in['doc_number'] ?? ''));
        $hasDoc = $docType !== '' && $docNumber !== '';

        // Sin correo no se puede identificar al comprador (ni cobrarle, ni darle acceso): se exige.
        // También evita que una búsqueda sin criterios devuelva un cliente cualquiera.
        if ($email === '') {
            throw ProblemException::validation(['email' => ['Ingresa un correo electrónico.']]);
        }

        $existing = Customer::query()
            ->when($hasDoc, fn ($q) => $q->where('tax_id_type', $docType)->where('tax_id', $docNumber))
            ->when(! $hasDoc, fn ($q) => $q->where('email', $email))
            ->first();
        if ($existing !== null) {
            // No se emite un comprobante a nombre de un documento ajeno (P2): si el documento ya
            // está registrado, el correo del comprador debe coincidir con el del cliente en ficha.
            // (Cuando el cliente se encontró por correo, la coincidencia es trivial.)
            if ($hasDoc && $email !== strtolower(trim((string) $existing->email))) {
                throw ProblemException::validation(['doc_number' => ['Ese documento ya está registrado con otro correo. Inicia sesión con tu cuenta o escríbenos para continuar.']]);
            }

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
