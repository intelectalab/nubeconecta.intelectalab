<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ComponentMetricResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'project_component_id' => $this->project_component_id,
            'metric' => $this->metric,
            'value' => $this->value,
            'unit' => $this->unit,
            'is_public' => (bool) $this->is_public,
            'source' => $this->source,
            'measured_at' => $this->measured_at,
            'version' => $this->version,
        ];
    }
}
