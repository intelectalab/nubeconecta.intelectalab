<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Resources;

use App\Modules\Automation\Models\WebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookEndpoint
 *
 * El secreto de firma NUNCA sale (ni su id ni su valor), salvo `plain_secret` en la
 * respuesta de creación y de rotación, que se enseña una sola vez al integrador.
 */
final class WebhookEndpointResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'url' => $this->url,
            'customer_id' => $this->customer_id,
            'events' => (array) $this->events,
            'is_active' => (bool) $this->is_active,
            'description' => $this->description,
            'has_secret' => $this->secret_id !== null,
            'deliveries' => [
                'succeeded' => (int) ($this->succeeded_count ?? 0),
                'failed' => (int) ($this->failed_count ?? 0),
                'pending' => (int) ($this->pending_count ?? 0),
                'next_retry_at' => optional($this->next_retry_at)->toIso8601String(),
            ],
            'version' => $this->version,
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'plain_secret' => $this->when($this->plain_secret !== null, fn () => $this->plain_secret),
        ];
    }
}
