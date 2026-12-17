<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ComponentDependencyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_component_id' => $this->from_component_id,
            'to_component_id' => $this->to_component_id,
            'kind' => $this->kind,
            'version' => $this->version,
            'created_at' => $this->created_at,
        ];
    }
}
