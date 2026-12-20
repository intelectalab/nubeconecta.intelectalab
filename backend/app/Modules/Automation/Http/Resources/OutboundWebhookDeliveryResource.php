<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Resources;

use App\Modules\Automation\Models\OutboundWebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OutboundWebhookDelivery */
final class OutboundWebhookDeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'webhook_endpoint_id' => $this->webhook_endpoint_id,
            'event_id' => $this->event_id,
            'event_type' => $this->event_type,
            'attempt' => (int) $this->attempt,
            'status' => $this->status,
            'response_status' => $this->response_status,
            'response_excerpt' => $this->response_excerpt,
            'next_retry_at' => optional($this->next_retry_at)->toIso8601String(),
            'delivered_at' => optional($this->delivered_at)->toIso8601String(),
            'payload' => $this->when($request->routeIs('*.show'), fn () => $this->payload),
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
