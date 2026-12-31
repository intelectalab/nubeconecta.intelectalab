<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tienda;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\CheckoutSession;
use App\Modules\Orders\Services\CartDisplayService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tienda servida por el Hub: superficie del carrito (prototipo del brief del carrito).
 * Páginas Blade con tema de la marca, sobre el API público del carrito y el checkout
 * de invitado. Vive en el host del inquilino (ResolveTenantFromHost fija la org por
 * subdominio). Para las páginas con token, la organización se toma del propio carrito.
 */
final class TiendaController extends Controller
{
    public function __construct(
        private readonly CartDisplayService $display,
        private readonly CurrentOrganization $org,
    ) {}

    /** Paso 3 — Carrito de compras. */
    public function carrito(Request $request): View|RedirectResponse
    {
        $token = $this->resolveToken($request);
        if ($token === null) {
            return view('tienda.carrito', $this->emptyCartData());
        }

        $cart = $this->display->findByToken($token);
        if ($cart === null) {
            return view('tienda.carrito', $this->emptyCartData());
        }

        // La organización de esta superficie es la del carrito (capacidad por token).
        $this->org->set((string) $cart->organization_id);

        $d = $this->display->present($cart);
        $brand = $this->brandPresentation((string) $cart->brand_id, (string) $cart->organization_id, (string) $cart->currency);
        $coupon = $cart->coupon_id !== null
            ? DB::table('coupons')->where('id', $cart->coupon_id)->value('code')
            : null;

        $carritoUrl = url('/tienda/carrito').'?c='.$token;

        // Retroceso/editar: cada línea de plan puede reabrir Configurar con su elección
        // (ciclo, SO, ubicación, disco) para modificarla; al guardar reemplaza esa línea.
        $editMap = [];
        foreach ($cart->items as $it) {
            if ($it->parent_item_id !== null || $it->domain_name !== null || $it->plan_id === null) {
                continue;
            }
            $cfg = is_array($it->config) ? $it->config : [];
            $q = ['plan' => (string) $it->plan_id, 'cycle' => (string) $it->plan_id, 'c' => $token, 'edit' => (string) $it->id];
            if (! empty($cfg['os'])) { $q['os'] = (string) $cfg['os']; }
            if (! empty($cfg['location_code'])) { $q['loc'] = (string) $cfg['location_code']; }
            if (! empty($cfg['disk_type'])) { $q['disk'] = (string) $cfg['disk_type']; }
            $editMap[(string) $it->id] = url('/tienda/configurar').'?'.http_build_query($q);
        }
        foreach ($d['rows'] as $i => $row) {
            $d['rows'][$i]['edit_url'] = ($row['kind'] === 'plan') ? ($editMap[$row['id']] ?? null) : null;
        }
        $configurarUrl = $editMap !== [] ? reset($editMap) : null;

        return view('tienda.carrito', [
            'brand' => $brand,
            'currency' => (string) $cart->currency,
            'step' => 3,
            'd' => $d,
            'coupon' => $coupon,
            'cartToken' => $token,
            'apiBase' => '/api/v1',
            'storeUrl' => $brand['store_url'],
            'accountUrl' => url('/tienda/cuenta').'?c='.$token,
            'cart' => ['count' => $d['count'], 'total' => $d['money']['total']],
            'cartUrl' => $carritoUrl,
            'configurarUrl' => $configurarUrl,
        ]);
    }

    /** Paso 4 — Su cuenta (datos del comprador + verificación de correo antes de pagar). */
    public function cuenta(Request $request): View|RedirectResponse
    {
        $token = $this->resolveToken($request);
        if ($token === null) {
            return redirect()->to(url('/tienda/carrito'));
        }

        $cart = $this->display->findByToken($token);
        if ($cart === null || $cart->items->isEmpty()) {
            return redirect()->to(url('/tienda/carrito').'?c='.$token);
        }

        $this->org->set((string) $cart->organization_id);
        $d = $this->display->present($cart);
        $brand = $this->brandPresentation((string) $cart->brand_id, (string) $cart->organization_id, (string) $cart->currency);

        return view('tienda.cuenta', [
            'brand' => $brand,
            'currency' => (string) $cart->currency,
            'step' => 4,
            'd' => $d,
            'cartToken' => $token,
            'apiBase' => '/api/v1',
            'storeUrl' => $brand['store_url'],
            'cartUrl' => url('/tienda/carrito').'?c='.$token,
            'payUrl' => url('/tienda/pago').'?c='.$token,
            'cart' => ['count' => $d['count'], 'total' => $d['money']['total']],
        ]);
    }

    /** Paso 2 — Configurar (elige ciclo, dominio y complementos; «Agregar al carrito» crea el carrito). */
    public function configurar(Request $request): View|RedirectResponse
    {
        $ref = trim((string) $request->query('plan', ''));
        if ($ref === '') {
            return redirect()->to(url('/tienda/carrito'));
        }

        // Plan de referencia (por id o código), sin scope: fija la org/marca de la superficie.
        $isUuid = preg_match('/^[0-9a-fA-F-]{36}$/', $ref) === 1;
        $plan = DB::table('plans')
            ->when($isUuid, fn ($q) => $q->where('id', $ref))
            ->when(! $isUuid, fn ($q) => $q->where('code', $ref))
            ->whereNull('deleted_at')
            ->first(['id', 'organization_id', 'product_id']);
        if ($plan === null) {
            return redirect()->to(url('/tienda/carrito'));
        }

        // Org de la superficie: la del host (ResolveTenantFromHost) debe coincidir; en local se
        // toma la del plan para poder revisar la pantalla sin subdominio.
        $hostOrg = $this->org->idOrNull();
        if ($hostOrg !== null && $hostOrg !== $plan->organization_id) {
            abort(404);
        }
        if ($hostOrg === null && ! app()->environment('local')) {
            abort(404);
        }
        $orgId = (string) $plan->organization_id;
        $this->org->set($orgId);

        $productId = (string) $plan->product_id;
        $product = DB::table('products')->where('id', $productId)->where('organization_id', $orgId)
            ->first(['id', 'name', 'code', 'billing_type', 'brand_id']);
        if ($product === null) {
            return redirect()->to(url('/tienda/carrito'));
        }

        // Marca que vende este producto en línea (listado de la org).
        $listing = DB::table('product_listings')
            ->where('product_id', $productId)->where('organization_id', $orgId)
            ->where('sellable_online', true)->whereNull('deleted_at')
            ->first(['brand_id']);
        $brandId = $listing->brand_id ?? $product->brand_id;
        if ($brandId === null) {
            return redirect()->to(url('/tienda/carrito'));
        }

        $currency = 'PEN';
        $cycles = $this->productCycles($productId, $orgId, (string) $brandId, $currency);
        if ($cycles === []) {
            return redirect()->to(url('/tienda/carrito'));
        }
        $addons = $this->productAddons($productId, $orgId, (string) $brandId, $currency);
        $vps = $this->vpsSpecs($productId, $orgId);
        $vpsCfg = $vps !== null ? $this->vpsConfigurator($orgId, $vps['location'], $currency) : null;
        $vpsTiers = $vps !== null ? $this->vpsTiers($orgId, (string) $brandId, $currency, $productId) : [];

        $brand = $this->brandPresentation((string) $brandId, $orgId, $currency);
        $selected = $this->defaultCycle($cycles);

        // Preselección opcional por query (retroceso/editar y cambio de tier conservan la elección).
        $preselect = [
            'cycle' => trim((string) $request->query('cycle', '')) ?: null,
            'os' => trim((string) $request->query('os', '')) ?: null,
            'loc' => trim((string) $request->query('loc', '')) ?: null,
            'disk' => trim((string) $request->query('disk', '')) ?: null,
        ];
        if ($preselect['cycle'] !== null) {
            foreach ($cycles as $c) {
                if ((string) ($c['id'] ?? '') === $preselect['cycle']) {
                    $selected = $preselect['cycle'];
                    break;
                }
            }
        }

        // El API del carrito resuelve la marca por su `code` (no por id); pásalo tal cual.
        $brandCode = (string) DB::table('brands')->where('id', $brandId)->where('organization_id', $orgId)->value('code');

        return view('tienda.configurar', [
            'brand' => $brand,
            'currency' => $currency,
            'step' => 2,
            'product' => ['id' => $productId, 'name' => (string) $product->name, 'code' => (string) $product->code],
            'brandCode' => $brandCode,
            'cycles' => $cycles,
            'selectedCycleId' => $selected,
            'addons' => $addons,
            'vps' => $vps,
            'vpsCfg' => $vpsCfg,
            'vpsTiers' => $vpsTiers,
            'preselect' => $preselect,
            'editToken' => trim((string) $request->query('c', '')) ?: null,
            'editItemId' => trim((string) $request->query('edit', '')) ?: null,
            'apiBase' => '/api/v1',
            'storeUrl' => $brand['store_url'],
            'carritoUrl' => url('/tienda/carrito'),
        ]);
    }

    /**
     * Ciclos (planes del producto) vendibles en línea, con precio actual y renovación.
     *
     * @return list<array<string,mixed>>
     */
    private function productCycles(string $productId, string $orgId, string $brandId, string $currency): array
    {
        $today = now()->toDateString();
        $plans = DB::table('plans as pl')
            ->join('product_listings as l', fn ($j) => $j->on('l.product_id', '=', 'pl.product_id')->where('l.brand_id', '=', $brandId))
            ->where('pl.product_id', $productId)->where('pl.organization_id', $orgId)
            ->where('l.organization_id', $orgId)
            ->whereNull('pl.deleted_at')->whereNull('l.deleted_at')
            ->where('pl.is_active', true)->where('l.sellable_online', true)
            ->orderBy('pl.created_at')
            ->get(['pl.id', 'pl.name', 'pl.cycle']);

        $order = ['monthly' => 1, 'quarterly' => 2, 'semiannual' => 3, 'annual' => 4, 'biennial' => 5, 'triennial' => 6, 'one_time' => 7];
        $months = ['monthly' => 1, 'quarterly' => 3, 'semiannual' => 6, 'annual' => 12, 'biennial' => 24, 'triennial' => 36, 'one_time' => 1];

        $rows = [];
        $monthlyNet = null;
        foreach ($plans as $pl) {
            $price = DB::table('plan_prices')->where('plan_id', $pl->id)->where('currency', $currency)
                ->where('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
                ->orderByDesc('effective_from')->first(['price_minor', 'promo_price_minor']);
            if ($price === null) {
                continue;
            }
            $base = (int) $price->price_minor;
            $net = ($price->promo_price_minor !== null && (int) $price->promo_price_minor < $base) ? (int) $price->promo_price_minor : $base;
            if ($net < 1) {
                continue;
            }
            if (($pl->cycle ?? null) === 'monthly') {
                $monthlyNet = $net;
            }
            $rows[] = [
                'id' => (string) $pl->id, 'cycle' => (string) $pl->cycle,
                'label' => $this->cycleWord((string) $pl->cycle),
                'net_minor' => $net, 'base_minor' => $base,
                'months' => $months[$pl->cycle] ?? 1,
                'price' => $this->fmtMoney($currency, $net),
                'renewal' => $this->fmtMoney($currency, $base),
            ];
        }
        // Descuento vs. equivalente mensual (si hay plan mensual).
        foreach ($rows as &$r) {
            $r['discount_pct'] = ($monthlyNet !== null && $r['months'] > 1 && $monthlyNet > 0)
                ? max(0, (int) round((1 - ($r['net_minor'] / ($monthlyNet * $r['months']))) * 100))
                : 0;
        }
        unset($r);
        usort($rows, fn ($a, $b) => ($order[$a['cycle']] ?? 9) <=> ($order[$b['cycle']] ?? 9));

        return $rows;
    }

    /**
     * Complementos del producto que tienen un plan vendible en línea con precio (se agregan como hijos).
     *
     * @return list<array<string,mixed>>
     */
    private function productAddons(string $productId, string $orgId, string $brandId, string $currency): array
    {
        $today = now()->toDateString();
        $addonProductIds = DB::table('product_addons')->where('product_id', $productId)
            ->pluck('addon_product_id')->map(fn ($v) => (string) $v)->all();
        if ($addonProductIds === []) {
            return [];
        }

        $rows = [];
        foreach ($addonProductIds as $apid) {
            $p = DB::table('products')->where('id', $apid)->where('organization_id', $orgId)
                ->whereNull('deleted_at')->where('is_active', true)->where('sellable_online', true)
                ->first(['id', 'name', 'code']);
            if ($p === null) {
                continue;
            }
            $plan = DB::table('plans as pl')
                ->join('product_listings as l', fn ($j) => $j->on('l.product_id', '=', 'pl.product_id')->where('l.brand_id', '=', $brandId))
                ->where('pl.product_id', $apid)->where('pl.organization_id', $orgId)
                ->whereNull('pl.deleted_at')->where('pl.is_active', true)->where('l.sellable_online', true)
                ->orderBy('pl.created_at')->first(['pl.id']);
            if ($plan === null) {
                continue;
            }
            $price = DB::table('plan_prices')->where('plan_id', $plan->id)->where('currency', $currency)
                ->where('effective_from', '<=', $today)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
                ->orderByDesc('effective_from')->first(['price_minor', 'promo_price_minor']);
            if ($price === null) {
                continue;
            }
            $base = (int) $price->price_minor;
            $net = ($price->promo_price_minor !== null && (int) $price->promo_price_minor < $base) ? (int) $price->promo_price_minor : $base;
            if ($net < 1) {
                continue;
            }
            $rows[] = [
                'product_id' => (string) $p->id, 'plan_id' => (string) $plan->id,
                'name' => (string) $p->name, 'net_minor' => $net, 'price' => $this->fmtMoney($currency, $net),
            ];
        }

        return $rows;
    }

    /**
     * Ficha técnica del VPS/dedicado (vps_plan_specs) para que el configurador muestre
     * especificaciones, sistema operativo y ubicación. Null si el producto no es un VPS
     * (sin ficha): el configurador se comporta como hosting (dominio). No inventa datos.
     *
     * @return array<string,mixed>|null
     */
    /**
     * Opciones configurables del VPS (bloques del configurador): ubicaciones, tipo de disco,
     * extras reales (backups/IP/almacenamiento) y mejoras ficticias de RAM/CPU (tarea asistida).
     * Los precios y las listas se leen de `settings` (placeholders editables); si falta el ajuste
     * se usan estos valores por defecto. Importes en minor (céntimos) de la misma moneda del plan.
     *
     * @return array{locations: list<array<string,mixed>>, location_default: ?string, disk_types: list<array<string,mixed>>, extras: list<array<string,mixed>>, ram: list<array<string,mixed>>, cpu: list<array<string,mixed>>}
     */
    private function vpsConfigurator(string $orgId, ?string $planLocation, string $currency): array
    {
        $settings = app(\App\Shared\Settings\SettingsReader::class);
        $get = static fn (string $key, mixed $default): mixed => $settings->get($key, $default) ?? $default;

        // Ubicaciones reales de Contabo (9 regiones / 11 ubicaciones). Sin Perú (Contabo no tiene DC ahí).
        $locations = (array) $get('tienda.vps.locations', [
            ['code' => 'eu_de', 'name' => 'Europa (Alemania)', 'flag' => '🇩🇪', 'fee_minor' => 0],
            ['code' => 'uk', 'name' => 'Reino Unido (Londres)', 'flag' => '🇬🇧', 'fee_minor' => 0],
            ['code' => 'us_east', 'name' => 'EE. UU. Este (Nueva York)', 'flag' => '🇺🇸', 'fee_minor' => 0],
            ['code' => 'us_central', 'name' => 'EE. UU. Centro (St. Louis)', 'flag' => '🇺🇸', 'fee_minor' => 0],
            ['code' => 'us_west', 'name' => 'EE. UU. Oeste (Seattle)', 'flag' => '🇺🇸', 'fee_minor' => 0],
            ['code' => 'sg', 'name' => 'Singapur', 'flag' => '🇸🇬', 'fee_minor' => 0],
            ['code' => 'jp', 'name' => 'Japón (Tokio)', 'flag' => '🇯🇵', 'fee_minor' => 0],
            ['code' => 'in', 'name' => 'India', 'flag' => '🇮🇳', 'fee_minor' => 0],
            ['code' => 'au', 'name' => 'Australia (Sídney)', 'flag' => '🇦🇺', 'fee_minor' => 0],
        ]);
        $locDefault = (string) $get('tienda.vps.location_default', 'us_east');

        // Si el plan anuncia una ubicación propia (p. ej. "Lima, Perú"), ofrécela como
        // primera opción y por defecto; las regiones del proveedor quedan como alternativas.
        if ($planLocation !== null && trim($planLocation) !== '') {
            $names = array_map(static fn ($l) => $l['name'] ?? '', $locations);
            if (! in_array($planLocation, $names, true)) {
                array_unshift($locations, ['code' => 'plan', 'name' => $planLocation, 'flag' => '🇵🇪', 'fee_minor' => 0]);
                $locDefault = 'plan';
            }
        }

        // Tipo de disco: NVMe (más rápido, menos GB) vs SSD (más capacidad). Opción real de Contabo.
        $diskTypes = (array) $get('tienda.vps.disk_types', [
            ['code' => 'nvme', 'name' => 'NVMe', 'note' => 'Más rápido', 'delta_minor' => 0],
            ['code' => 'ssd', 'name' => 'SSD', 'note' => 'El doble de capacidad', 'delta_minor' => 0],
        ]);

        // Extras reales (precios placeholder, editables en Ajustes). 'assisted' = tarea asistida.
        $extras = (array) $get('tienda.vps.extras', [
            ['code' => 'backups', 'name' => 'Backups automáticos', 'note' => 'Copias diarias gestionadas', 'price_minor' => 0, 'assisted' => true],
            ['code' => 'ipv4', 'name' => 'IPv4 adicional', 'note' => 'Una dirección IP extra', 'price_minor' => 0, 'assisted' => true],
            ['code' => 'storage', 'name' => 'Almacenamiento extra 100 GB', 'note' => 'Disco adicional', 'price_minor' => 0, 'assisted' => true],
        ]);

        // Mejoras ficticias de RAM/CPU (Contabo no las da a la carta → tarea asistida).
        $ram = (array) $get('tienda.vps.ram_upgrades', [
            ['code' => '8', 'label' => '+8 GB', 'delta_minor' => 0, 'assisted' => true],
            ['code' => '16', 'label' => '+16 GB', 'delta_minor' => 0, 'assisted' => true],
            ['code' => '32', 'label' => '+32 GB', 'delta_minor' => 0, 'assisted' => true],
        ]);
        $cpu = (array) $get('tienda.vps.cpu_upgrades', [
            ['code' => '2', 'label' => '+2 vCPU', 'delta_minor' => 0, 'assisted' => true],
            ['code' => '4', 'label' => '+4 vCPU', 'delta_minor' => 0, 'assisted' => true],
        ]);

        // Si la ubicación por defecto no está en la lista, cae a la primera.
        $codes = array_column($locations, 'code');
        if (! in_array($locDefault, $codes, true)) {
            $locDefault = $codes[0] ?? null;
        }

        // Preformatea los importes para la vista (los placeholders en 0 no muestran precio).
        $withFee = function (array $rows, string $key): array {
            return array_map(function (array $r) use ($key) {
                $minor = (int) ($r[$key] ?? 0);
                $r['fee_minor'] = $minor;
                $r['fee'] = $minor > 0 ? $this->fmtMoney($r['__cur'] ?? 'PEN', $minor) : null;
                unset($r['__cur']);

                return $r;
            }, $rows);
        };
        $tag = static fn (array $rows): array => array_map(static function (array $r) use ($currency) {
            $r['__cur'] = $currency;

            return $r;
        }, $rows);

        return [
            'locations' => $withFee($tag(array_values($locations)), 'fee_minor'),
            'location_default' => $locDefault,
            'disk_types' => $withFee($tag(array_values($diskTypes)), 'delta_minor'),
            'extras' => $withFee($tag(array_values($extras)), 'price_minor'),
            'ram' => $withFee($tag(array_values($ram)), 'delta_minor'),
            'cpu' => $withFee($tag(array_values($cpu)), 'delta_minor'),
        ];
    }

    /**
     * Escalera de planes VPS (tiers) de la misma marca, para elegir VPS 1→4 como bloques.
     * Devuelve [] si solo hay un tier (no tiene sentido comparar). El actual se marca.
     *
     * @return list<array<string,mixed>>
     */
    private function vpsTiers(string $orgId, string $brandId, string $currency, string $currentProductId): array
    {
        $rows = DB::table('vps_plan_specs as v')
            ->join('products as pr', 'pr.id', '=', 'v.product_id')
            ->join('product_listings as l', function ($j) use ($brandId) {
                $j->on('l.product_id', '=', 'pr.id')->where('l.brand_id', '=', $brandId);
            })
            ->where('v.organization_id', $orgId)
            ->where('l.sellable_online', true)
            ->whereNull('l.deleted_at')
            ->whereNull('pr.deleted_at')
            ->orderBy('v.vcpu')->orderBy('v.ram_mb')
            ->get(['pr.id', 'pr.name', 'pr.code', 'v.vcpu', 'v.ram_mb', 'v.disk_gb', 'v.disk_type', 'v.transfer_gb']);

        if ($rows->count() < 2) {
            return [];
        }

        // Familia del producto actual: su nombre sin el número de tier final (p. ej. "VPS 2" → "VPS",
        // "VPS Windows 3" → "VPS Windows"). El ladder compara solo tiers de la misma familia.
        $family = static fn (string $name): string => trim((string) preg_replace('/\s*\d+\s*$/', '', $name));
        $currentFamily = null;
        foreach ($rows as $r) {
            if ((string) $r->id === $currentProductId) {
                $currentFamily = $family((string) $r->name);
                break;
            }
        }

        $tiers = [];
        foreach ($rows as $r) {
            if ($currentFamily !== null && $family((string) $r->name) !== $currentFamily) {
                continue; // otra familia (p. ej. Windows o Storage): no es el mismo tipo de plan
            }
            $pid = (string) $r->id;
            $cycles = $this->productCycles($pid, $orgId, $brandId, $currency);
            if ($cycles === []) {
                continue;
            }
            $minNet = null;
            $minPlan = null;
            foreach ($cycles as $c) {
                $net = (int) ($c['net_minor'] ?? 0);
                if ($minNet === null || $net < $minNet) {
                    $minNet = $net;
                    $minPlan = (string) ($c['id'] ?? '');
                }
            }
            $ram = (int) $r->ram_mb >= 1024 && (int) $r->ram_mb % 1024 === 0 ? ((int) $r->ram_mb / 1024).' GB' : (int) $r->ram_mb.' MB';
            $disk = (int) $r->disk_gb.' GB'.($r->disk_type !== null ? ' '.strtoupper((string) $r->disk_type) : '');
            $tiers[] = [
                'product_id' => $pid,
                'name' => (string) $r->name,
                'vcpu' => (int) $r->vcpu,
                'ram' => $ram,
                'disk' => $disk,
                'from_price' => $this->fmtMoney($currency, (int) $minNet),
                'url' => url('/tienda/configurar').'?plan='.rawurlencode((string) $minPlan),
                'current' => $pid === $currentProductId,
            ];
        }

        return count($tiers) >= 2 ? $tiers : [];
    }

    private function vpsSpecs(string $productId, string $orgId): ?array
    {
        $s = DB::table('vps_plan_specs')->where('product_id', $productId)->where('organization_id', $orgId)
            ->first(['vcpu', 'ram_mb', 'disk_gb', 'transfer_gb', 'os_options', 'is_managed', 'location', 'cpu_model', 'disk_type']);
        if ($s === null) {
            return null;
        }

        $ram = (int) $s->ram_mb >= 1024 && (int) $s->ram_mb % 1024 === 0
            ? ((int) $s->ram_mb / 1024).' GB'
            : (int) $s->ram_mb.' MB';
        $transfer = $s->transfer_gb === null
            ? 'Sin límite'
            : ((int) $s->transfer_gb >= 1024 && (int) $s->transfer_gb % 1024 === 0 ? ((int) $s->transfer_gb / 1024).' TB' : (int) $s->transfer_gb.' GB');
        $diskType = $s->disk_type !== null ? strtoupper((string) $s->disk_type) : null;

        return [
            'vcpu' => (int) $s->vcpu,
            'ram' => $ram,
            'disk' => (int) $s->disk_gb.' GB'.($diskType !== null ? ' '.$diskType : ''),
            'disk_type_code' => $s->disk_type !== null ? strtolower((string) $s->disk_type) : null,
            'transfer' => $transfer,
            'cpu_model' => $s->cpu_model !== null ? (string) $s->cpu_model : null,
            'managed' => (bool) $s->is_managed,
            'location' => $s->location !== null && trim((string) $s->location) !== '' ? (string) $s->location : null,
            'os_options' => $this->pgTextArray($s->os_options),
        ];
    }

    /**
     * Convierte un `text[]` de PostgreSQL (`{a,b,c}`, tal como lo entrega el driver) a lista PHP.
     *
     * @return list<string>
     */
    private function pgTextArray(mixed $value): array
    {
        $raw = trim((string) ($value ?? ''), '{}');
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $v): string => trim($v, " \"'"),
            str_getcsv($raw),
        ), static fn (string $v): bool => $v !== ''));
    }

    /** @param list<array<string,mixed>> $cycles */
    private function defaultCycle(array $cycles): string
    {
        foreach ($cycles as $c) {
            if ($c['cycle'] === 'annual') {
                return $c['id'];
            }
        }

        return $cycles[0]['id'];
    }

    private function cycleWord(string $cycle): string
    {
        return match ($cycle) {
            'monthly' => 'Mensual', 'quarterly' => 'Trimestral', 'semiannual' => 'Semestral',
            'annual' => 'Anual', 'biennial' => 'Bienal', 'triennial' => 'Trienal', 'one_time' => 'Pago único',
            default => ucfirst($cycle),
        };
    }

    private function fmtMoney(string $currency, int $minor): string
    {
        return ($currency === 'USD' ? 'US$' : 'S/').' '.number_format($minor / 100, 2, '.', ' ');
    }

    /** Paso 5 — Pago (cobro con tarjeta vía la pasarela; el total queda congelado en la sesión). */
    public function pago(Request $request): View|RedirectResponse
    {
        $token = $this->resolveToken($request);
        if ($token === null) {
            return redirect()->to(url('/tienda/carrito'));
        }
        $cart = $this->display->findByToken($token);
        if ($cart === null || $cart->items->isEmpty()) {
            return redirect()->to(url('/tienda/carrito').'?c='.$token);
        }
        $this->org->set((string) $cart->organization_id);

        $sid = $this->resolveSessionId($request);
        $session = $sid !== null
            ? CheckoutSession::query()->where('id', $sid)->where('cart_id', $cart->id)->first()
            : null;

        $cuentaUrl = url('/tienda/cuenta').'?c='.$token;
        if ($session === null || $session->email_verified_at === null) {
            return redirect()->to($cuentaUrl);
        }
        if (in_array($session->status, ['paid', 'completed'], true)) {
            return redirect()->to(url('/tienda/confirmacion').'?c='.$token.'&s='.$session->id);
        }
        if (in_array($session->status, ['expired', 'cancelled'], true)) {
            return redirect()->to($cuentaUrl);
        }

        $d = $this->display->present($cart);
        // El total mostrado en Pago es el CONGELADO de la sesión (lo que se cobra), no el del carrito
        // vivo: una edición posterior del carrito vence las sesiones abiertas, pero una ya en pago
        // mantiene su total; en ambos casos la pantalla coincide con el cobro.
        $d = $this->withFrozenTotals($d, (string) $cart->currency, (array) $session->snapshot, (int) $session->total_minor);
        $brand = $this->brandPresentation((string) $cart->brand_id, (string) $cart->organization_id, (string) $cart->currency);
        $inReview = in_array($session->status, ['manual_review', 'awaiting_validation'], true);

        return view('tienda.pago', [
            'brand' => $brand,
            'currency' => (string) $cart->currency,
            'step' => 5,
            'd' => $d,
            'cartToken' => $token,
            'sessionId' => (string) $session->id,
            'inReview' => $inReview,
            'apiBase' => '/api/v1',
            'storeUrl' => $brand['store_url'],
            'cartUrl' => url('/tienda/carrito').'?c='.$token,
            'accountUrl' => $cuentaUrl,
            'confirmUrl' => url('/tienda/confirmacion').'?c='.$token.'&s='.$session->id,
            'cart' => ['count' => $d['count'], 'total' => $d['money']['total']],
        ]);
    }

    /** Paso 6 — Confirmación (retorno desde la pasarela; lee el estado de la sesión de compra). */
    public function confirmacion(Request $request): View|RedirectResponse
    {
        $token = $this->resolveToken($request);
        if ($token === null) {
            return redirect()->to(url('/tienda/carrito'));
        }
        $cart = $this->display->findByToken($token);
        if ($cart === null) {
            return redirect()->to(url('/tienda/carrito'));
        }
        $this->org->set((string) $cart->organization_id);

        $sid = $this->resolveSessionId($request);
        $session = $sid !== null
            ? CheckoutSession::query()->where('id', $sid)->where('cart_id', $cart->id)->first()
            : null;
        if ($session === null) {
            return redirect()->to(url('/tienda/carrito').'?c='.$token);
        }

        $state = match ($session->status) {
            'paid', 'completed' => 'success',
            'awaiting_payment', 'awaiting_validation' => 'pending',
            'manual_review' => 'review',
            default => 'failed',
        };

        $orderNumber = $session->order_id !== null
            ? DB::table('orders')->where('id', $session->order_id)->value('number')
            : null;

        $when = $session->paid_at ?? $session->created_at;

        $d = $this->display->present($cart);
        $brand = $this->brandPresentation((string) $cart->brand_id, (string) $cart->organization_id, (string) $cart->currency);

        return view('tienda.confirmacion', [
            'brand' => $brand,
            'currency' => (string) $cart->currency,
            'step' => 6,
            'd' => $d,
            'state' => $state,
            'orderNumber' => $orderNumber,
            'purchaseDate' => $this->longDate($when),
            'cartToken' => $token,
            'sessionId' => (string) $session->id,
            'apiBase' => '/api/v1',
            'storeUrl' => $brand['store_url'],
            'payUrl' => url('/tienda/pago').'?c='.$token.'&s='.$session->id,
            'cart' => ['count' => $state === 'success' ? 0 : $d['count'], 'total' => $state === 'success' ? $this->zero((string) $cart->currency) : $d['money']['total']],
            'cartUrl' => url('/tienda/carrito').'?c='.$token,
        ]);
    }

    /**
     * Sustituye los importes del resumen por los CONGELADOS de la sesión (snapshot): así la pantalla
     * de Pago muestra exactamente lo que se cobrará, aunque el carrito vivo haya cambiado.
     *
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function withFrozenTotals(array $d, string $currency, array $snapshot, int $totalMinor): array
    {
        $subtotal = (int) ($snapshot['subtotal_minor'] ?? $d['total_minor'] ?? $totalMinor);
        $discount = (int) ($snapshot['discount_minor'] ?? 0);
        $tax = (int) ($snapshot['tax_minor'] ?? 0);
        $total = (int) ($snapshot['total_minor'] ?? $totalMinor);

        $d['has_discount'] = $discount > 0;
        $d['total_minor'] = $total;
        $d['money'] = [
            'subtotal' => $this->fmtMoney($currency, $subtotal),
            'discount' => $this->fmtMoney($currency, $discount),
            'base' => $this->fmtMoney($currency, $subtotal - $discount),
            'tax' => $this->fmtMoney($currency, $tax),
            'total' => $this->fmtMoney($currency, $total),
        ];

        return $d;
    }

    /** Fecha larga en español: "29 de diciembre de 2026". */
    private function longDate(mixed $when): string
    {
        if ($when === null) {
            return '';
        }
        $c = \Illuminate\Support\Carbon::parse($when);
        $months = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return $c->day.' de '.$months[(int) $c->month].' de '.$c->year;
    }

    private function zero(string $currency): string
    {
        return ($currency === 'USD' ? 'US$' : 'S/').' 0.00';
    }

    /** Id de la sesión de compra desde la query (?s=) o la cookie. */
    private function resolveSessionId(Request $request): ?string
    {
        $q = trim((string) $request->query('s', ''));
        $v = $q !== '' ? $q : trim((string) $request->cookie('hub_checkout', ''));

        return preg_match('/^[0-9a-fA-F-]{36}$/', $v) === 1 ? $v : null;
    }

    /** Token desde la query (?c=) o la cookie del carrito. */
    private function resolveToken(Request $request): ?string
    {
        $q = trim((string) $request->query('c', ''));
        if ($q !== '' && preg_match('/^[A-Za-z0-9]{20,64}$/', $q)) {
            return $q;
        }
        $cookie = trim((string) $request->cookie('hub_cart', ''));

        return $cookie !== '' && preg_match('/^[A-Za-z0-9]{20,64}$/', $cookie) ? $cookie : null;
    }

    /** @return array<string, mixed> */
    private function emptyCartData(): array
    {
        $brand = $this->brandPresentation(null, $this->org->idOrNull(), 'PEN');

        return [
            'brand' => $brand,
            'currency' => 'PEN',
            'step' => 3,
            'd' => ['count' => 0, 'currency' => 'PEN', 'rows' => [], 'domains' => [], 'has_discount' => false, 'money' => [], 'total_minor' => 0],
            'coupon' => null,
            'cartToken' => null,
            'apiBase' => '/api/v1',
            'storeUrl' => $brand['store_url'],
            'accountUrl' => '#',
        ];
    }

    /**
     * Presentación de la marca para la tienda (datos públicos, sin costos/proveedor).
     *
     * @return array<string, mixed>
     */
    private function brandPresentation(?string $brandId, ?string $orgId, string $currency): array
    {
        $name = 'NubeConecta';
        $theme = [];
        $supportEmail = null;
        $site = null;

        if ($brandId !== null && $orgId !== null) {
            $brand = DB::table('brands')->where('id', $brandId)->where('organization_id', $orgId)
                ->first(['name', 'theme', 'support_email', 'domain']);
            if ($brand !== null) {
                $name = (string) $brand->name;
                $supportEmail = $brand->support_email;
                $theme = is_string($brand->theme ?? null) ? (json_decode((string) $brand->theme, true) ?: []) : (array) ($brand->theme ?? []);
                $site = $this->publicSiteUrl($brand->domain);
            }
        }

        // La web pública de la marca (catálogo del que vino el comprador). En el host del
        // inquilino `/` redirige al panel, así que no sirve como «volver al catálogo».
        $catalog = $site ?? url('/');

        $light = $theme['tokens']['colors']['light'] ?? [];

        return [
            'name' => $name,
            'tag' => $theme['tagline'] ?? null,
            'logo_url' => $theme['logo_url'] ?? null,
            'primary' => $this->hex($light['primary'] ?? null, '#0F5FA8'),
            'deep_navy' => $this->hex($light['deep_navy'] ?? ($theme['navy'] ?? null), '#0B2239'),
            'support_email' => $supportEmail,
            'phone' => $theme['phone'] ?? null,
            'hours' => $theme['hours'] ?? null,
            'country' => $theme['country'] ?? 'Perú',
            'currency' => $currency,
            'home_url' => $catalog,
            'store_url' => $catalog,
            'portal_url' => url('/portal'),
            'support_url' => url('/ayuda'),
            'terms_url' => url('/terminos-y-condiciones'),
            'privacy_url' => url('/politica-de-privacidad'),
            'refunds_url' => url('/reembolsos-y-cancelaciones'),
            'complaints_url' => url('/libro-de-reclamaciones'),
        ];
    }

    /** Valida un hex #RRGGBB; usa el por defecto si no lo es (evita inyección en el <style>). */
    private function hex(?string $value, string $default): string
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? $value : $default;
    }

    /**
     * Normaliza el dominio público de la marca a una URL http(s) absoluta, o null si no hay.
     * Acepta tanto `https://www.ejemplo.com` como `ejemplo.com`.
     */
    private function publicSiteUrl(mixed $domain): ?string
    {
        $domain = is_string($domain) ? trim($domain) : '';
        if ($domain === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $domain)) {
            $domain = 'https://'.ltrim($domain, '/');
        }
        $host = parse_url($domain, PHP_URL_HOST);
        if ($host === null || $host === false || ! str_contains((string) $host, '.')) {
            return null;
        }

        return rtrim($domain, '/');
    }
}
