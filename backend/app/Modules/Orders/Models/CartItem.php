<?php

declare(strict_types=1);

namespace App\Modules\Orders\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tabla canónica `cart_items`: una línea del carrito. Precio unitario congelado
 * (`unit_price_minor`) de plan_prices o domain_tld_prices. Un dominio, SSL o correo
 * ligado a un hosting apunta a su línea con `parent_item_id`.
 */
class CartItem extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const DOMAIN_ACTIONS = ['register', 'transfer', 'existing'];

    protected $table = 'cart_items';

    protected $fillable = [
        'cart_id', 'product_id', 'plan_id', 'parent_item_id', 'quantity', 'unit_price_minor',
        'currency', 'domain_name', 'domain_action', 'availability_checked_at', 'config',
    ];

    protected $attributes = ['version' => 1, 'config' => '{}', 'quantity' => 1];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price_minor' => 'integer',
            'version' => 'integer',
            'config' => 'array',
            'availability_checked_at' => 'datetime',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** Línea madre (p. ej. el hosting al que se liga este dominio). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_item_id');
    }

    /** Líneas ligadas a esta (dominio, SSL, correo). */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_item_id');
    }
}
