<?php

declare(strict_types=1);

namespace App\Modules\Orders\Models;

use App\Modules\Brands\Models\Brand;
use App\Modules\Customers\Models\Customer;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabla canónica `carts` (M-ORD; compra en línea, historias 346/347). Carrito
 * anónimo (identificado por `token_hash`) hasta que el cliente inicia sesión.
 * Los totales en `*_minor` son enteros y cumplen total = subtotal - descuento + IGV.
 */
class Cart extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['open', 'abandoned', 'converted', 'expired'];

    protected $table = 'carts';

    protected $fillable = [
        'brand_id', 'wp_site_id', 'token_hash', 'customer_id', 'user_id', 'currency',
        'coupon_id', 'contact_email', 'attribution', 'last_activity_at', 'expires_at',
    ];

    protected $attributes = [
        'version' => 1,
        'status' => 'open',
        'subtotal_minor' => 0,
        'discount_minor' => 0,
        'tax_minor' => 0,
        'total_minor' => 0,
        'attribution' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'version' => 'integer',
            'attribution' => 'array',
            'last_activity_at' => 'datetime',
            'abandoned_at' => 'datetime',
            'abandoned_notice_sent_at' => 'datetime',
            'expires_at' => 'datetime',
            'converted_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('created_at')->orderBy('id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
