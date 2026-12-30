<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Orders\Models\CheckoutSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vista de la compra en línea para el portal del cliente. Muestra el estado, el total
 * congelado y el detalle del snapshot; nunca datos internos (reglas de riesgo, hash de IP).
 *
 * @mixin CheckoutSession
 */
final class PortalCheckoutSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var CheckoutSession $s */
        $s = $this->resource;
        $currency = (string) $s->currency;
        $snapshot = (array) $s->snapshot;

        return [
            'id' => (string) $s->id,
            'status' => (string) $s->status,
            'currency' => $currency,
            'total' => ['currency' => $currency, 'amount_minor' => (int) $s->total_minor],
            'needs_review' => $s->status === 'manual_review',
            'email_verified' => $s->email_verified_at !== null,
            // Lista para pagar cuando está abierta y el correo del comprador está verificado.
            'payable' => $s->status === 'open' && $s->email_verified_at !== null,
            'items' => array_map(static fn (array $i): array => [
                'product_id' => $i['product_id'] ?? null,
                'plan_id' => $i['plan_id'] ?? null,
                'quantity' => $i['quantity'] ?? '1',
                'unit_price' => ['currency' => $currency, 'amount_minor' => (int) ($i['unit_price_minor'] ?? 0)],
                'domain_name' => $i['domain_name'] ?? null,
                'domain_action' => $i['domain_action'] ?? null,
            ], (array) ($snapshot['items'] ?? [])),
            'totals' => [
                'currency' => $currency,
                'subtotal_minor' => (int) ($snapshot['subtotal_minor'] ?? 0),
                'discount_minor' => (int) ($snapshot['discount_minor'] ?? 0),
                'tax_minor' => (int) ($snapshot['tax_minor'] ?? 0),
                'total_minor' => (int) ($snapshot['total_minor'] ?? $s->total_minor),
            ],
            'expires_at' => optional($s->expires_at)->toIso8601String(),
            'created_at' => optional($s->created_at)->toIso8601String(),
        ];
    }
}
