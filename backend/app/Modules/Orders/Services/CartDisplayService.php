<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use Illuminate\Support\Facades\DB;

/**
 * Presenta un carrito para la tienda servida por el Hub (render en servidor).
 * Enriquece cada línea con datos PÚBLICOS del catálogo (nombre, SKU, ciclo,
 * renovación) leídos con DB::table como ya hace CartService; nunca costos,
 * proveedor ni márgenes (CLAUDE.md regla #5). No muta nada.
 */
final class CartDisplayService
{
    /** Resuelve el carrito por su token (capacidad del comprador), sin scope de org. */
    public function findByToken(string $token): ?Cart
    {
        /** @var Cart|null $cart */
        $cart = Cart::query()->withoutGlobalScopes()
            ->where('token_hash', hash('sha256', trim($token)))
            ->with(['items' => fn ($q) => $q->withoutGlobalScopes()->orderBy('created_at')])
            ->first();

        return $cart;
    }

    /**
     * @return array<string, mixed> Estructura lista para Blade: líneas agrupadas y totales.
     */
    public function present(Cart $cart): array
    {
        $currency = (string) $cart->currency;
        $orgId = (string) $cart->organization_id;

        /** @var array<int, CartItem> $items */
        $items = $cart->items->all();

        // Catálogo de apoyo para los ids presentes (una consulta por tipo).
        $productIds = array_values(array_unique(array_filter(array_map(fn (CartItem $i) => (string) $i->product_id, $items))));
        $planIds = array_values(array_unique(array_filter(array_map(fn (CartItem $i) => $i->plan_id !== null ? (string) $i->plan_id : null, $items))));

        $products = $productIds === [] ? collect() : DB::table('products')
            ->where('organization_id', $orgId)->whereIn('id', $productIds)
            ->get(['id', 'name', 'code', 'billing_type'])->keyBy('id');

        $plans = $planIds === [] ? collect() : DB::table('plans')
            ->where('organization_id', $orgId)->whereIn('id', $planIds)
            ->get(['id', 'name', 'cycle'])->keyBy('id');

        $renewals = $planIds === [] ? collect() : $this->renewalPrices($planIds, $currency);

        // Agrupar: líneas madre y sus hijas (dominio/SSL/correo ligados).
        $children = [];
        foreach ($items as $it) {
            if ($it->parent_item_id !== null) {
                $children[(string) $it->parent_item_id][] = $it;
            }
        }

        $rows = [];
        foreach ($items as $it) {
            if ($it->parent_item_id !== null) {
                continue; // se muestra bajo su madre
            }
            $rows[] = $this->row($it, $products, $plans, $renewals, $currency, $children[(string) $it->id] ?? []);
        }

        $domains = [];
        foreach ($items as $it) {
            if ($it->domain_name !== null && ($it->domain_action ?? null) !== 'existing') {
                $domains[] = (string) $it->domain_name;
            }
        }

        $subtotal = (int) $cart->subtotal_minor;
        $discount = (int) $cart->discount_minor;
        $tax = (int) $cart->tax_minor;
        $total = (int) $cart->total_minor;
        $count = 0;
        foreach ($items as $it) {
            if ($it->parent_item_id === null) {
                $count++;
            }
        }

        return [
            'currency' => $currency,
            'rows' => $rows,
            'count' => $count,
            'domains' => array_values(array_unique($domains)),
            'has_discount' => $discount > 0,
            'money' => [
                'subtotal' => $this->fmt($currency, $subtotal),
                'discount' => $this->fmt($currency, $discount),
                'base' => $this->fmt($currency, $subtotal - $discount),
                'tax' => $this->fmt($currency, $tax),
                'total' => $this->fmt($currency, $total),
            ],
            'total_minor' => $total,
        ];
    }

    /** @return array<string, mixed> */
    private function row(CartItem $it, $products, $plans, $renewals, string $currency, array $children): array
    {
        $isDomain = $it->domain_name !== null;
        $product = $products->get((string) $it->product_id);
        $plan = $it->plan_id !== null ? $plans->get((string) $it->plan_id) : null;

        $qty = (int) round((float) $it->quantity);
        $unit = (int) $it->unit_price_minor;
        $lineMinor = $unit * max(1, $qty);

        if ($isDomain) {
            $name = 'Registro de dominio';
            $action = (string) ($it->domain_action ?? 'register');
            if ($action === 'transfer') {
                $name = 'Transferencia de dominio';
            } elseif ($action === 'existing') {
                $name = 'Dominio existente';
            }
            $meta = [$it->domain_name];
            if ($plan === null && $product !== null) {
                $name = (string) $product->name;
            }
        } else {
            $name = $product !== null ? (string) $product->name : 'Servicio';
            $meta = [];
            if ($it->domain_name !== null) {
                $meta[] = 'Dominio: '.$it->domain_name;
            }
        }

        $cycleLabel = $this->cycleLabel($plan->cycle ?? null);
        $renewalMinor = $plan !== null ? ($renewals[(string) $it->plan_id] ?? null) : null;

        $childRows = [];
        foreach ($children as $child) {
            $childRows[] = $this->childRow($child, $products, $currency);
        }

        return [
            'id' => (string) $it->id,
            'kind' => $isDomain ? 'domain' : 'plan',
            'name' => $name,
            'sku' => $product !== null ? (string) $product->code : null,
            'meta' => $meta,
            'quantity' => $qty,
            // La tienda en línea vende una unidad por línea (el cumplimiento crea un servicio por línea):
            // sin selector de cantidad, para no ofrecer algo que no se entregaría (regla #12).
            'can_qty' => false,
            'is_free' => $lineMinor === 0,
            'included_badge' => $lineMinor === 0 && $isDomain,
            'price' => $this->fmt($currency, $lineMinor),
            'cycle_label' => $cycleLabel,
            'renewal_label' => $renewalMinor !== null ? $this->fmt($currency, $renewalMinor) : null,
            'renewal_unit' => $this->cycleUnit($plan->cycle ?? null),
            'children' => $childRows,
        ];
    }

    /** @return array<string, mixed> */
    private function childRow(CartItem $child, $products, string $currency): array
    {
        $product = $products->get((string) $child->product_id);
        $qty = max(1, (int) round((float) $child->quantity));
        $lineMinor = (int) $child->unit_price_minor * $qty;
        $label = $child->domain_name !== null
            ? $child->domain_name
            : ($product !== null ? (string) $product->name : 'Complemento');

        return [
            'label' => $label,
            'is_free' => $lineMinor === 0,
            'price' => $this->fmt($currency, $lineMinor),
        ];
    }

    /** Precio base de renovación por plan (precio no promocional vigente). */
    private function renewalPrices(array $planIds, string $currency)
    {
        $today = now()->toDateString();

        return DB::table('plan_prices')
            ->whereIn('plan_id', $planIds)->where('currency', $currency)
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')
            ->get(['plan_id', 'price_minor'])
            ->groupBy('plan_id')
            ->map(fn ($g) => (int) $g->first()->price_minor);
    }

    private function cycleLabel(?string $cycle): ?string
    {
        return match ($cycle) {
            'monthly' => 'Ciclo mensual',
            'quarterly' => 'Ciclo trimestral',
            'semiannual' => 'Ciclo semestral',
            'annual', 'yearly' => 'Ciclo anual',
            'biennial' => 'Ciclo bienal',
            'triennial' => 'Ciclo trienal',
            'one_time' => 'Pago único',
            default => $cycle !== null ? 'Ciclo '.$cycle : null,
        };
    }

    private function cycleUnit(?string $cycle): string
    {
        return match ($cycle) {
            'monthly' => 'mes',
            'quarterly' => 'trimestre',
            'semiannual' => 'semestre',
            'biennial' => '2 años',
            'triennial' => '3 años',
            default => 'año',
        };
    }

    /** Formato peruano del brief: "S/ 1 234.56" (espacio de miles, símbolo por moneda). */
    private function fmt(string $currency, int $minor): string
    {
        $symbol = $currency === 'USD' ? 'US$' : 'S/';

        return $symbol.' '.number_format($minor / 100, 2, '.', ' ');
    }
}
