<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Domains\Services\Whois\DomainName;
use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carrito de la compra en línea (M-ORD, historias 346/347). Arma un carrito anónimo
 * por token, agrega/quita líneas de plan y aplica cupón. **El precio siempre lo fija el
 * servidor** desde el catálogo vigente (`plans`/`plan_prices`/`product_listings`), nunca
 * el navegador (RN-ORD-019). El IGV se lee de `tax_rates` (regla #1: ningún valor de
 * negocio en el código). Los totales cumplen `total = subtotal − descuento + IGV`.
 *
 * Tramo 1 cubre planes (hosting). El dominio dentro del carrito llega en el Tramo 2.
 */
final class CartService
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly SettingsReader $settings,
        private readonly DomainLookup $domainLookup,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Crea un carrito anónimo para la marca de origen y devuelve el token en claro UNA sola vez
     * (solo se guarda su sha256). La organización es la del contexto (resuelta por host).
     *
     * @param  array<string, mixed>  $attribution
     * @return array{cart: Cart, token: string}
     */
    public function create(string $brandCode, string $currency, array $attribution = []): array
    {
        $orgId = $this->organization->id();
        $this->assertOnlineSalesEnabled();
        $brand = $this->resolveBrand($brandCode, $orgId);
        $currency = $this->normalizeCurrency($currency);

        $token = Str::random(48);
        $cart = new Cart;
        $cart->brand_id = $brand->id;
        $cart->token_hash = hash('sha256', $token);
        $cart->currency = $currency;
        $cart->attribution = $this->cleanAttribution($attribution);
        $cart->last_activity_at = now();
        $cart->expires_at = now()->addDays($this->cartExpiryDays());
        $cart->save();

        return ['cart' => $this->recalculate($cart), 'token' => $token];
    }

    /** Resuelve el carrito ABIERTO por su token (en el contexto/organización actual) o 404. */
    public function findByToken(string $token): Cart
    {
        $token = trim($token);
        if ($token === '') {
            throw ProblemException::notFound();
        }
        $cart = Cart::query()->where('token_hash', hash('sha256', $token))->first();
        if ($cart === null || $cart->status !== 'open') {
            throw ProblemException::notFound();
        }

        return $this->recalculate($cart);
    }

    /**
     * Agrega una línea de plan (hosting) al carrito. El precio sale del catálogo; cualquier
     * precio enviado por el cliente se ignora (RN-ORD-019).
     *
     * @param  array<string, mixed>  $in
     */
    public function addItem(Cart $cart, array $in): Cart
    {
        $this->assertOpen($cart);

        // Una línea es o un plan o un dominio (registrar/trasladar/propio).
        if (($in['domain_action'] ?? null) !== null || ($in['domain_name'] ?? null) !== null) {
            return $this->addDomain($cart, $in);
        }

        $productId = trim((string) ($in['product_id'] ?? ''));
        $planId = trim((string) ($in['plan_id'] ?? ''));
        if ($productId === '' || $planId === '') {
            throw ProblemException::validation(['plan_id' => ['Elige un plan para agregar al carrito.']]);
        }

        [$plan, $netMinor] = $this->resolvePlanLine((string) $cart->brand_id, (string) $cart->organization_id, $productId, $planId, (string) $cart->currency);

        $item = new CartItem;
        $item->cart_id = $cart->id;
        $item->product_id = (string) $plan->product_id;
        $item->plan_id = (string) $plan->id;
        // Una unidad por línea de plan: el cumplimiento de la compra en línea crea un servicio por
        // línea (un servicio = una cuenta en el proveedor). Vender >1 cobraría de más sin entregarlo.
        $item->quantity = '1.000';
        $item->unit_price_minor = $netMinor;        // NETO del catálogo; el IGV lo añade el total
        $item->currency = (string) $cart->currency;
        $item->config = $this->cleanConfig($in['config'] ?? []);
        $item->save();

        return $this->recalculate($cart);
    }

    /**
     * Agrega un dominio al carrito (Tramo 2, historia 347): registrar, trasladar o usar el propio.
     * El dominio puede colgar de un hosting del carrito (`parent_item_id`): quitar el hosting lo quita.
     * El precio (NETO) sale de `domain_tld_prices`; cualquier precio del cliente se ignora (RN-ORD-019).
     * La disponibilidad para `register` la decide el registrador (RN-ORD-020): nunca «disponible» si no
     * respondió con claridad. El código EPP de un traslado NO se guarda aquí: se pide al pagar (Tramo 3).
     *
     * @param  array<string, mixed>  $in
     */
    private function addDomain(Cart $cart, array $in): Cart
    {
        $action = (string) ($in['domain_action'] ?? '');
        if (! in_array($action, CartItem::DOMAIN_ACTIONS, true)) {
            throw ProblemException::validation(['domain_action' => ['Indica si el dominio es nuevo, un traslado o uno que ya tienes.']]);
        }
        [$label, $tld] = DomainName::split((string) ($in['domain_name'] ?? ''));
        if ($tld === null) {
            throw ProblemException::validation(['domain_name' => ['Escribe el dominio con su extensión, por ejemplo miempresa.com.']]);
        }
        $domain = $label.'.'.$tld;
        $currency = (string) $cart->currency;
        $orgId = (string) $cart->organization_id;
        $parentId = $this->resolveParentItem($cart, $in['parent_item_id'] ?? null);

        $net = 0;
        $checkedAt = null;
        $config = ['tld' => $tld, 'domain_action' => $action];

        if ($action === 'register') {
            $this->assertDomainPurchaseEnabled();
            $years = $this->normalizeYears($in['years'] ?? 1);
            $net = $this->domainPriceNet($orgId, $tld, 'register', $years, $currency)
                ?? throw ProblemException::validation(['domain_name' => ["No vendemos la extensión .{$tld} en línea para {$years} año(s)."]]);
            $this->assertRegistrable($domain, $tld);
            $checkedAt = now();
            $config['years'] = $years;
        } elseif ($action === 'transfer') {
            $this->assertDomainPurchaseEnabled();
            $this->assertTransferable($orgId, $domain, $tld);
            $net = $this->domainPriceNet($orgId, $tld, 'transfer', 1, $currency)
                ?? throw ProblemException::validation(['domain_name' => ["La extensión .{$tld} no se puede trasladar en línea."]]);
        }
        // 'existing': el cliente ya tiene el dominio; no se cobra ni se consulta al registrador.

        $item = new CartItem;
        $item->cart_id = $cart->id;
        $item->product_id = $this->domainProductId();
        $item->plan_id = null;
        $item->parent_item_id = $parentId;
        $item->quantity = '1.000';
        $item->unit_price_minor = $net;
        $item->currency = $currency;
        $item->domain_name = $domain;
        $item->domain_action = $action;
        $item->availability_checked_at = $checkedAt;
        $item->config = $config;
        $item->save();

        return $this->recalculate($cart);
    }

    /**
     * Cambia el plan, el ciclo (otro plan del mismo producto) o la cantidad de una línea.
     * El precio se vuelve a tomar del catálogo.
     *
     * @param  array<string, mixed>  $in
     */
    public function updateItem(Cart $cart, string $itemId, array $in): Cart
    {
        $this->assertOpen($cart);
        $item = $cart->items()->whereKey($itemId)->first();
        if ($item === null) {
            throw ProblemException::notFound();
        }

        $planId = array_key_exists('plan_id', $in) ? trim((string) $in['plan_id']) : (string) $item->plan_id;
        $productId = array_key_exists('product_id', $in) ? trim((string) $in['product_id']) : (string) $item->product_id;
        if ($planId === '' || $productId === '') {
            throw ProblemException::validation(['plan_id' => ['El plan no es válido.']]);
        }

        [$plan, $netMinor] = $this->resolvePlanLine((string) $cart->brand_id, (string) $cart->organization_id, $productId, $planId, (string) $cart->currency);
        $item->product_id = (string) $plan->product_id;
        $item->plan_id = (string) $plan->id;
        $item->unit_price_minor = $netMinor;
        // Las líneas de plan son de una unidad (ver addItem): no se admite cambiar la cantidad.
        $item->quantity = '1.000';
        if (array_key_exists('config', $in)) {
            $item->config = $this->cleanConfig($in['config']);
        }
        $item->save();

        return $this->recalculate($cart);
    }

    /** Quita una línea del carrito. Quitar un plan quita también sus líneas ligadas (Tramo 2). */
    public function removeItem(Cart $cart, string $itemId): Cart
    {
        $this->assertOpen($cart);
        $item = $cart->items()->whereKey($itemId)->first();
        if ($item === null) {
            throw ProblemException::notFound();
        }
        $cart->items()->where('parent_item_id', $item->id)->delete();
        $item->delete();

        return $this->recalculate($cart);
    }

    /** Aplica un cupón vigente de la marca del carrito; uno de otra marca/producto da 422. */
    public function applyCoupon(Cart $cart, string $code): Cart
    {
        $this->assertOpen($cart);
        $code = trim($code);
        if ($code === '') {
            throw ProblemException::validation(['code' => ['Ingresa un código de cupón.']]);
        }
        $primary = $this->primaryPlanItem($cart);
        if ($primary === null) {
            throw ProblemException::validation(['code' => ['Agrega un plan antes de aplicar un cupón.']]);
        }
        $coupon = $this->resolveCoupon($cart, (string) $primary->product_id, $code);  // lanza 422 si no resuelve
        $cart->coupon_id = $coupon->id;
        $cart->save();

        return $this->recalculate($cart);
    }

    /** Quita el cupón del carrito. */
    public function removeCoupon(Cart $cart): Cart
    {
        $this->assertOpen($cart);
        $cart->coupon_id = null;
        $cart->save();

        return $this->recalculate($cart);
    }

    /**
     * Actualiza la moneda o el correo de contacto (para el aviso de carrito abandonado).
     * Cambiar la moneda revalora todas las líneas con el catálogo.
     *
     * @param  array<string, mixed>  $in
     */
    public function updateCart(Cart $cart, array $in): Cart
    {
        $this->assertOpen($cart);
        if (array_key_exists('currency', $in)) {
            $cart->currency = $this->normalizeCurrency((string) $in['currency']);
        }
        if (array_key_exists('contact_email', $in)) {
            $email = trim((string) $in['contact_email']);
            $cart->contact_email = $email === '' ? null : $email;
        }
        $cart->save();

        // Revalorar las líneas con la moneda vigente (el precio lo fija el catálogo).
        foreach ($cart->items()->get() as $item) {
            if ($item->plan_id !== null) {
                [, $netMinor] = $this->resolvePlanLine((string) $cart->brand_id, (string) $cart->organization_id, (string) $item->product_id, (string) $item->plan_id, (string) $cart->currency);
                $item->unit_price_minor = $netMinor;
                $item->currency = (string) $cart->currency;
                $item->save();
            }
        }

        return $this->recalculate($cart);
    }

    /**
     * Recalcula subtotal, descuento, IGV y total del carrito desde sus líneas y el catálogo.
     * Se llama tras cada cambio y al leerlo, para que el total mostrado sea siempre el vigente.
     */
    public function recalculate(Cart $cart): Cart
    {
        $items = $cart->items()->get();
        $lines = $items->map(fn (CartItem $i): array => [
            'amount_minor' => OrderTotals::lineAmount($i->quantity, (int) $i->unit_price_minor),
            'taxed' => true,  // los planes de hosting son afectos a IGV
        ])->all();

        $subtotal = array_sum(array_column($lines, 'amount_minor'));
        $discount = $this->couponDiscount($cart, $items, (int) $subtotal);
        $rate = $this->taxRatePercent((string) $cart->organization_id);
        $tax = OrderTotals::tax(max(0, (int) $subtotal - $discount), $rate);

        $cart->subtotal_minor = (int) $subtotal;
        $cart->discount_minor = $discount;
        $cart->tax_minor = $tax;
        $cart->total_minor = (int) $subtotal - $discount + $tax;
        $cart->last_activity_at = now();
        $cart->save();

        $cart->setRelation('items', $items);

        return $cart;
    }

    // --- internos -------------------------------------------------------------------

    private function assertOpen(Cart $cart): void
    {
        if ($cart->status !== 'open') {
            throw ProblemException::badRequest('El carrito ya no está abierto.');
        }

        // Al cambiar el carrito, vence cualquier compra confirmada aún sin pago en curso: su total
        // quedó congelado y ya no refleja el carrito. Así la pantalla de Pago nunca muestra un total
        // distinto del que se cobraría, y el comprador puede volver a confirmar sin chocar con el
        // bloqueo de "una compra activa por carrito". Las que ya iniciaron pago no se tocan (su
        // borrador de factura está congelado y es lo que se cobra).
        DB::table('checkout_sessions')
            ->where('cart_id', $cart->id)
            ->whereIn('status', ['open', 'manual_review'])
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    private function resolveBrand(string $code, string $orgId): object
    {
        $code = trim($code);
        $brand = DB::table('brands')->where('organization_id', $orgId)->where('code', $code)
            ->where('status', '!=', 'disabled')->whereNull('deleted_at')
            ->first(['id', 'code']);
        if ($brand === null) {
            throw ProblemException::validation(['brand' => ['No encontramos la marca de origen.']]);
        }

        return $brand;
    }

    /**
     * Resuelve el plan vendible en línea de la marca y su precio NETO del primer periodo
     * (promo si corresponde). Mismo criterio que el catálogo público: un plan oculto,
     * inactivo o borrado no se puede comprar por su UUID.
     *
     * @return array{0: object, 1: int}
     */
    private function resolvePlanLine(string $brandId, string $orgId, string $productId, string $planId, string $currency): array
    {
        $today = now()->toDateString();
        $plan = DB::table('plans as pl')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('product_listings as l', fn ($j) => $j->on('l.product_id', '=', 'p.id')->where('l.brand_id', '=', $brandId))
            ->where('pl.id', $planId)
            ->where('pl.product_id', $productId)
            ->where('l.organization_id', $orgId)
            ->whereNull('pl.deleted_at')->whereNull('p.deleted_at')->whereNull('l.deleted_at')
            ->where('pl.is_active', true)->where('p.is_active', true)
            ->where('p.sellable_online', true)->where('l.sellable_online', true)
            ->where(fn ($q) => $q->whereNull('p.brand_id')->orWhere('p.brand_id', $brandId))
            ->first(['pl.id', 'pl.product_id', 'pl.cycle']);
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
        $net = ($price->promo_price_minor !== null && (int) $price->promo_price_minor < (int) $price->price_minor)
            ? (int) $price->promo_price_minor : (int) $price->price_minor;
        if ($net < 1) {
            throw ProblemException::validation(['plan_id' => ['El plan no tiene un precio cobrable en línea.']]);
        }

        return [$plan, $net];
    }

    /**
     * Resuelve el cupón del código para la marca/producto del carrito, o lanza 422. Mismas
     * reglas que el checkout: de la organización, activo, vigente, sin agotar usos, global o
     * de la marca del carrito, y —si está acotado a un producto— del producto indicado.
     */
    private function resolveCoupon(Cart $cart, string $productId, string $code): object
    {
        $today = now()->toDateString();
        $coupon = DB::table('coupons')
            ->where('organization_id', $cart->organization_id)
            ->whereRaw('lower(code) = lower(?)', [$code])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('brand_id')->orWhere('brand_id', $cart->brand_id))
            ->where(fn ($q) => $q->whereNull('product_id')->orWhere('product_id', $productId))
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses'))
            ->where(fn ($q) => $q->whereNull('currency')->orWhere('currency', $cart->currency))
            ->first(['id', 'code', 'discount_type', 'discount_percent', 'discount_minor', 'currency', 'brand_id', 'product_id']);
        if ($coupon === null) {
            throw ProblemException::validation(['code' => ['El cupón no es válido o ya no está vigente.']]);
        }

        return $coupon;
    }

    /**
     * Descuento vigente del cupón del carrito sobre el plan principal. Si el cupón dejó de ser
     * válido (p. ej. cambió la marca o la moneda), se descarta y el descuento es 0.
     *
     * @param  \Illuminate\Support\Collection<int, CartItem>  $items
     */
    private function couponDiscount(Cart $cart, $items, int $subtotal): int
    {
        if ($cart->coupon_id === null || $subtotal <= 0) {
            return 0;
        }
        $primary = $items->first(fn (CartItem $i) => $i->plan_id !== null && $i->parent_item_id === null);
        if ($primary === null) {
            $cart->coupon_id = null;

            return 0;
        }
        $stored = DB::table('coupons')->where('organization_id', $cart->organization_id)->where('id', $cart->coupon_id)->first(['code']);
        try {
            $coupon = $this->resolveCoupon($cart, (string) $primary->product_id, (string) ($stored->code ?? ''));
        } catch (ProblemException) {
            $cart->coupon_id = null;   // cupón ya no válido para el carrito actual: se descarta

            return 0;
        }
        $primaryNet = OrderTotals::lineAmount($primary->quantity, (int) $primary->unit_price_minor);
        $raw = $coupon->discount_type === 'percent'
            ? (int) round($primaryNet * (float) $coupon->discount_percent / 100)
            : (int) $coupon->discount_minor;

        return max(0, min($raw, $primaryNet - 1, $subtotal - 1));
    }

    private function primaryPlanItem(Cart $cart): ?CartItem
    {
        return $cart->items()->whereNotNull('plan_id')->whereNull('parent_item_id')->orderBy('created_at')->first();
    }

    private function taxRatePercent(string $orgId): string
    {
        $today = now()->toDateString();
        $rate = DB::table('tax_rates')->where('organization_id', $orgId)->where('code', 'igv')
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->value('rate_percent');

        return $rate !== null ? (string) $rate : '0';
    }

    private function assertOnlineSalesEnabled(): void
    {
        if (! (bool) $this->settings->get('orders.online.enabled')) {
            throw ProblemException::forbidden('La compra en línea no está activa.');
        }
    }

    private function assertDomainPurchaseEnabled(): void
    {
        if (! $this->settings->bool('orders.online.domain_purchase_enabled', false)) {
            throw ProblemException::forbidden('La compra de dominios en línea no está activa.');
        }
    }

    /** La línea madre de un dominio debe ser un plan (hosting) del mismo carrito, o ninguna. */
    private function resolveParentItem(Cart $cart, mixed $parentId): ?string
    {
        $parentId = $parentId === null ? null : trim((string) $parentId);
        if ($parentId === null || $parentId === '') {
            return null;
        }
        $parent = $cart->items()->whereKey($parentId)->whereNotNull('plan_id')->first();
        if ($parent === null) {
            throw ProblemException::validation(['parent_item_id' => ['El dominio debe ligarse a un plan del carrito.']]);
        }

        return (string) $parent->id;
    }

    /** Precio NETO vigente de una operación de dominio para la extensión, años y moneda; null si no hay. */
    private function domainPriceNet(string $orgId, string $tld, string $operation, int $years, string $currency): ?int
    {
        $today = now()->toDateString();
        $ext = DB::table('domain_extensions')->where('organization_id', $orgId)->where('tld', $tld)
            ->where('is_active', true)->where('sellable_online', true)
            ->first(['default_registrar_id', 'allows_transfer_in']);
        if ($ext === null || ($operation === 'transfer' && ! (bool) $ext->allows_transfer_in)) {
            return null;
        }
        $net = DB::table('domain_tld_prices')->where('organization_id', $orgId)->where('tld', $tld)
            ->where('operation', $operation)->where('years', $years)->where('currency', $currency)
            ->where('provider_id', $ext->default_registrar_id)
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->value('price_minor');

        return ($net !== null && (int) $net >= 1) ? (int) $net : null;
    }

    /** El dominio debe estar libre según el registrador (RN-ORD-020); si no, 422 y no se agrega. */
    private function assertRegistrable(string $domain, string $tld): void
    {
        if ($this->alreadyOurs($domain)) {
            throw ProblemException::validation(['domain_name' => ['Ese dominio ya está con nosotros o su registro está en curso.']]);
        }
        $status = $this->domainLookup->lookup(Str::before($domain, '.'), $tld)['status'];
        if ($status !== 'available') {
            throw ProblemException::validation(['domain_name' => [match ($status) {
                'registered' => 'Ese dominio ya está registrado. Prueba con otro o trasládalo.',
                'reserved' => 'Esa extensión reserva este dominio. Elige otro.',
                default => 'No pudimos confirmar que el dominio esté libre. Inténtalo en unos minutos.',
            }]]);
        }
    }

    /** El dominio debe existir y poder trasladarse; el código EPP se pide al pagar (Tramo 3). */
    private function assertTransferable(string $orgId, string $domain, string $tld): void
    {
        if ($this->alreadyOurs($domain)) {
            throw ProblemException::validation(['domain_name' => ['Ese dominio ya está con nosotros o su traslado está en curso.']]);
        }
        $status = $this->domainLookup->lookup(Str::before($domain, '.'), $tld)['status'];
        if ($status === 'available') {
            throw ProblemException::validation(['domain_name' => ['Ese dominio no está registrado: puedes registrarlo como nuevo.']]);
        }
        if ($status !== 'registered') {
            throw ProblemException::validation(['domain_name' => ['No pudimos comprobar ese dominio. Inténtalo en unos minutos.']]);
        }
    }

    /** Ya es de un cliente nuestro, o ya se pagó y está por registrarse o trasladarse. */
    private function alreadyOurs(string $domain): bool
    {
        $orgId = $this->organization->id();

        return DB::table('domains')->where('organization_id', $orgId)->where('name', $domain)
            ->whereNull('deleted_at')->whereNotIn('status', ['transferred_out', 'not_found'])->exists();
    }

    /** Producto interno «Registro de dominio» de la organización; se crea la primera vez. */
    private function domainProductId(): string
    {
        $org = $this->organization->id();
        $find = fn (): ?string => DB::table('products')->where('organization_id', $org)->where('code', 'DOMAIN-REGISTRATION')->value('id');
        if (($id = $find()) !== null) {
            return (string) $id;
        }
        $category = DB::table('product_categories')->where('organization_id', $org)->where('kind', 'domain')->orderBy('created_at')->value('id');
        if ($category === null) {
            DB::table('product_categories')->insertOrIgnore(['id' => (string) Str::uuid7(), 'organization_id' => $org, 'code' => 'dominios', 'name' => 'Dominios', 'kind' => 'domain']);
            $category = DB::table('product_categories')->where('organization_id', $org)->where('code', 'dominios')->value('id');
        }
        if (DB::table('products')->insertOrIgnore(['id' => $new = (string) Str::uuid7(), 'organization_id' => $org, 'code' => 'DOMAIN-REGISTRATION', 'category_id' => $category, 'name' => 'Registro de dominio', 'billing_type' => 'recurring', 'provisioning_rule' => 'manual', 'sellable_online' => false]) > 0) {
            $this->audit->record('product.created', 'product', $new, null, ['code' => 'DOMAIN-REGISTRATION'], ['origin' => 'cart'], null, ['type' => 'system', 'id' => null]);
        }

        return (string) $find();
    }

    private function normalizeYears(mixed $years): int
    {
        return max(1, min(10, is_numeric($years) ? (int) $years : 1));
    }

    private function cartExpiryDays(): int
    {
        return max(1, (int) $this->settings->get('orders.online.cart_expiry_days'));
    }

    private function normalizeCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));

        return in_array($currency, ['PEN', 'USD'], true) ? $currency : 'PEN';
    }

    /** @param  mixed  $attribution @return array<string, mixed> */
    private function cleanAttribution(mixed $attribution): array
    {
        return is_array($attribution) ? array_slice($attribution, 0, 20, true) : [];
    }

    /** @param  mixed  $config @return array<string, mixed> */
    private function cleanConfig(mixed $config): array
    {
        return is_array($config) ? array_slice($config, 0, 20, true) : [];
    }
}
