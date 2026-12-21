<?php

declare(strict_types=1);

namespace App\Modules\Automation\Models;

use App\Shared\Database\Casts\PgTextArray;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Endpoint de webhook (AUT). Los salientes (direction='outbound') son la función
 * `outbound_webhooks` del inquilino: una URL que recibe, firmados, los eventos de
 * negocio que elija. El secreto de firma vive en la bóveda (secret_id). Los entrantes
 * (direction='inbound') son de los proveedores y no se gestionan por esta función.
 */
class WebhookEndpoint extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'webhook_endpoints';

    protected $fillable = [
        'direction', 'provider', 'url', 'customer_id', 'events',
        'secret_id', 'is_active', 'description',
    ];

    protected $attributes = ['version' => 1, 'direction' => 'outbound', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'events' => PgTextArray::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<OutboundWebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(OutboundWebhookDelivery::class);
    }
}
