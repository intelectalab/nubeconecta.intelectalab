<?php

declare(strict_types=1);

namespace App\Modules\Automation\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Intento de entrega de un webhook saliente (AUT). Un registro por intento
 * (UNIQUE endpoint+event+attempt): idempotencia y reintentos con espera creciente.
 */
class OutboundWebhookDelivery extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['pending', 'succeeded', 'failed'];

    protected $table = 'outbound_webhook_deliveries';

    protected $fillable = [
        'webhook_endpoint_id', 'event_id', 'event_type', 'payload', 'attempt',
        'status', 'response_status', 'response_excerpt', 'next_retry_at', 'delivered_at',
    ];

    protected $attributes = ['version' => 1, 'attempt' => 1, 'status' => 'pending'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'next_retry_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WebhookEndpoint, $this> */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
