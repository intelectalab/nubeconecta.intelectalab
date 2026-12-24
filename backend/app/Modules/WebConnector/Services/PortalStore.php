<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Services\OrderTotals;
use App\Modules\WebConnector\Models\WpSite;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/**
 * La tienda del área del cliente (RN-ORD-018): el mismo catálogo, los mismos precios y el mismo cobro
 * que la web de su marca, para quien ya inició sesión.
 */
final class PortalStore
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly CardPaymentService $cards,
        private readonly SettingsReader $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->bool('orders.online.enabled', true) && $this->settings->bool('portal.actions.purchase.enabled', true) && $this->cards->enabled();
    }

    public function assertEnabled(): void
    {
        if (! $this->enabled()) {
            throw new ProblemException(409, 'portal_purchase_disabled', 'La compra en línea no está disponible por ahora. Escríbanos y le ayudamos.');
        }
    }

    /** Punto de venta de la marca del cliente. No es una web registrada: solo dice qué marca vende. */
    public function site(Customer $customer): WpSite
    {
        $brand = $customer->origin_brand_id ?? DB::table('services')->where('customer_id', $customer->id)->whereNull('deleted_at')->orderByDesc('created_at')->value('brand_id');
        if ($brand === null) {
            throw new ProblemException(409, 'customer_without_brand', 'Su cuenta aún no tiene una marca asignada. Escríbanos y lo resolvemos.');
        }

        return (new WpSite)->forceFill(['organization_id' => $customer->organization_id, 'brand_id' => $brand]);
    }

    /** Moneda de la cuenta si la pasarela la cobra; si no, la primera que cobre. */
    public function currency(Customer $customer): string
    {
        $allowed = $this->cards->currencies();
        $own = trim((string) $customer->currency);

        return in_array($own, $allowed, true) ? $own : ($allowed[0] ?? 'PEN');
    }

    /** Planes en venta de la marca, con el precio que se pagará (IGV incluido). @return list<array<string, mixed>> */
    public function plans(WpSite $site, string $currency): array
    {
        $today = now()->toDateString();
        $current = static fn ($q) => $q->where('effective_from', '<=', $today)->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>', $today));
        $rows = DB::table('plans as pl')->join('products as p', 'p.id', '=', 'pl.product_id')->join('product_categories as c', 'c.id', '=', 'p.category_id')
            ->join('product_listings as l', fn ($j) => $j->on('l.product_id', '=', 'p.id')->where('l.brand_id', '=', $site->brand_id))
            ->leftJoin('hosting_package_specs as h', 'h.product_id', '=', 'p.id')
            ->joinLateral(DB::table('plan_prices')->select('price_minor', 'promo_price_minor')->whereColumn('plan_id', 'pl.id')->where('currency', $currency)->tap($current)->orderByDesc('effective_from')->limit(1), 'pr')
            ->where('l.organization_id', $site->organization_id)->whereNull('pl.deleted_at')->whereNull('p.deleted_at')->whereNull('l.deleted_at')
            ->where('pl.is_active', true)->where('p.is_active', true)->where('p.sellable_online', true)->where('l.sellable_online', true)->where('p.requires_contract', false)
            ->where(fn ($q) => $q->whereNull('p.brand_id')->orWhere('p.brand_id', $site->brand_id))
            ->where(fn ($q) => $q->whereNull('l.visible_from')->orWhere('l.visible_from', '<=', $today))->where(fn ($q) => $q->whereNull('l.visible_until')->orWhere('l.visible_until', '>', $today))
            ->where('pr.price_minor', '>', 0)->orderBy('c.name')->orderBy('l.sort_order')->orderBy('pr.price_minor')->limit(200)
            ->get(['pl.id', 'pl.name', 'pl.cycle', 'p.id as product_id', 'p.name as product', 'p.description', 'c.name as category', 'c.kind', 'l.display_name', 'l.is_featured', 'h.disk_mb', 'h.id as hosting', 'pr.price_minor', 'pr.promo_price_minor']);
        $rate = $this->checkout->taxRatePercent((string) $site->organization_id) ?? '0';
        $gross = static fn (int $net): int => $net + OrderTotals::tax($net, $rate);

        return $rows->map(function (object $r) use ($gross): array {
            $names = json_decode((string) $r->display_name, true);
            $promo = $r->promo_price_minor !== null && (int) $r->promo_price_minor < (int) $r->price_minor;

            return ['plan_id' => $r->id, 'product_id' => $r->product_id, 'product' => is_array($names) ? ($names['es'] ?? (reset($names) ?: $r->product)) : $r->product, 'name' => $r->name, 'description' => $r->description, 'category' => $r->category,
                'cycle' => $r->cycle, 'featured' => (bool) $r->is_featured, 'disk_mb' => $r->disk_mb === null ? null : (int) $r->disk_mb, 'needs_domain' => self::needsDomain($r->kind, $r->hosting),
                'first_total_minor' => $gross((int) ($promo ? $r->promo_price_minor : $r->price_minor)), 'renew_total_minor' => $gross((int) $r->price_minor)];
        })->all();
    }

    public function planNeedsDomain(string $planId): bool
    {
        $row = DB::table('plans as pl')->join('products as p', 'p.id', '=', 'pl.product_id')->join('product_categories as c', 'c.id', '=', 'p.category_id')->leftJoin('hosting_package_specs as h', 'h.product_id', '=', 'p.id')->where('pl.id', $planId)->first(['c.kind', 'h.id as hosting']);

        return $row !== null && self::needsDomain($row->kind, $row->hosting);
    }

    private static function needsDomain(?string $kind, ?string $hosting): bool
    {
        return $hosting !== null || in_array($kind, ['shared_hosting', 'reseller_hosting'], true);
    }
}
