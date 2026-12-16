<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->makeHidden(['acknowledgedBy', 'customer'])->toArray();
        $data['acknowledged_by_name'] = $this->whenLoaded('acknowledgedBy', fn () => $this->acknowledgedBy?->name);
        $data['customer'] = $this->whenLoaded('customer', fn () => $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->trade_name ?: $this->customer->legal_name] : null);

        return $data;
    }
}
