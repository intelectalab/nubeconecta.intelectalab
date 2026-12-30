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

/**
 * Tabla canónica `checkout_sessions`: la compra en línea que confirma un cliente
 * con sesión. Total congelado (`total_minor`), `snapshot` de líneas/precios/cupón,
 * términos aceptados, verificación de correo y captcha, y el único pedido que genera.
 * Un carrito tiene a lo sumo una compra en curso (índice parcial del esquema).
 */
class CheckoutSession extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['open', 'manual_review', 'awaiting_payment', 'awaiting_validation', 'paid', 'completed', 'expired', 'cancelled'];

    protected $table = 'checkout_sessions';

    protected $fillable = [
        'cart_id', 'customer_id', 'user_id', 'brand_id', 'idempotency_key', 'currency',
        'total_minor', 'snapshot', 'terms_contract_id', 'terms_accepted_at', 'captcha_verified_at',
        'risk_flags', 'ip_hash', 'expires_at',
    ];

    protected $attributes = ['version' => 1, 'status' => 'open', 'risk_flags' => '[]'];

    protected function casts(): array
    {
        return [
            'total_minor' => 'integer',
            'version' => 'integer',
            'email_verification_attempts' => 'integer',
            'snapshot' => 'array',
            'risk_flags' => 'array',
            'terms_accepted_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'email_verification_expires_at' => 'datetime',
            'email_verification_sent_at' => 'datetime',
            'captcha_verified_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
