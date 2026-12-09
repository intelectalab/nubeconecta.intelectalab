<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Modules\Brands\Models\Brand;
use App\Modules\Catalog\Models\Product;

/**
 * Cupón o promoción (porcentaje o monto fijo), opcionalmente limitado a una marca
 * o producto y a una vigencia. `uses_count` lo lleva el canje (fuera de este CRUD);
 * solo los `is_public` se exponen en el bloque 'promocion' del widget embebible.
 */
class Coupon extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'coupons';

    protected $fillable = [
        'code', 'description', 'discount_type', 'discount_percent', 'discount_minor', 'currency',
        'brand_id', 'product_id', 'valid_from', 'valid_until', 'max_uses', 'is_active', 'is_public',
    ];

    protected $attributes = ['version' => 1, 'uses_count' => 0];

    protected function casts(): array
    {
        return [
            'discount_percent' => 'decimal:3', 'discount_minor' => 'integer',
            'valid_from' => 'date', 'valid_until' => 'date',
            'max_uses' => 'integer', 'uses_count' => 'integer',
            'is_active' => 'boolean', 'is_public' => 'boolean', 'version' => 'integer',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
