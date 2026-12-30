<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista pública del carrito (compra en línea), con la forma del esquema `Cart` del contrato.
 * Expone solo lo visible para el comprador: marca de origen, moneda, líneas con precio NETO
 * del catálogo y totales (Money) con IGV incluido en `total`. Nunca costos, proveedor,
 * márgenes ni notas internas (CLAUDE.md regla #5). El token del carrito no viaja aquí: se
 * entrega una sola vez al crearlo (lo añade el controlador con `->additional`).
 *
 * @mixin Cart
 */
final class PublicCartResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Cart $cart */
        $cart = $this->resource;
        $currency = (string) $cart->currency;

        return [
            'id' => (string) $cart->id,
            'brand_id' => (string) $cart->brand_id,
            'wp_site_id' => $cart->wp_site_id !== null ? (string) $cart->wp_site_id : null,
            'currency' => $currency,
            'status' => (string) $cart->status,
            'coupon_id' => $cart->coupon_id !== null ? (string) $cart->coupon_id : null,
            'subtotal' => $this->money($currency, (int) $cart->subtotal_minor),
            'discount' => $this->money($currency, (int) $cart->discount_minor),
            'tax' => $this->money($currency, (int) $cart->tax_minor),
            'total' => $this->money($currency, (int) $cart->total_minor),
            'items' => $cart->items->map(fn (CartItem $item): array => [
                'id' => (string) $item->id,
                'product_id' => (string) $item->product_id,
                'plan_id' => $item->plan_id !== null ? (string) $item->plan_id : null,
                'parent_item_id' => $item->parent_item_id !== null ? (string) $item->parent_item_id : null,
                'quantity' => (string) $item->quantity,
                'unit_price' => $this->money((string) $item->currency, (int) $item->unit_price_minor),
                'currency' => (string) $item->currency,
                'domain_name' => $item->domain_name,
                'domain_action' => $item->domain_action,
            ])->all(),
            'attribution' => (array) $cart->attribution,
            'contact_email_masked' => $this->maskEmail($cart->contact_email),
            'last_activity_at' => optional($cart->last_activity_at)->toIso8601String(),
            'expires_at' => optional($cart->expires_at)->toIso8601String(),
        ];
    }

    /** @return array{currency: string, amount_minor: int} */
    private function money(string $currency, int $amountMinor): array
    {
        return ['currency' => $currency, 'amount_minor' => $amountMinor];
    }

    private function maskEmail(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return null;
        }
        [$user, $domain] = explode('@', $email, 2);
        $head = mb_substr($user, 0, 1);

        return $head.str_repeat('*', max(1, mb_strlen($user) - 1)).'@'.$domain;
    }
}
