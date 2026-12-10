<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CouponResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'description' => $this->description,
            'discount_type' => $this->discount_type,
            'discount_percent' => $this->discount_percent === null ? null : (float) $this->discount_percent,
            'discount_minor' => $this->discount_minor, 'currency' => $this->currency,
            'brand_id' => $this->brand_id, 'brand_name' => $this->whenLoaded('brand', fn () => $this->brand?->name),
            'product_id' => $this->product_id, 'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'valid_from' => $this->valid_from?->toDateString(), 'valid_until' => $this->valid_until?->toDateString(),
            'max_uses' => $this->max_uses, 'uses_count' => $this->uses_count,
            'is_active' => $this->is_active, 'is_public' => $this->is_public, 'version' => $this->version,
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
