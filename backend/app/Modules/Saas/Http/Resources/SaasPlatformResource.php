<?php

declare(strict_types=1);

namespace App\Modules\Saas\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SaasPlatformResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $a = $this->resource->getAttributes();
        return [
            'id' => $this->id, 'code' => $this->code, 'name' => $this->name, 'product_kind' => $this->product_kind,
            'cloud_project_id' => $this->cloud_project_id, 'server_id' => $this->server_id,
            'cost_allocation_method' => $this->cost_allocation_method, 'status' => $this->status,
            'base_version' => $this->base_version, 'owner_user_id' => $this->owner_user_id,
            'instances_count' => isset($a['instances_count']) ? (int) $a['instances_count'] : null,
            'version' => (int) $this->version,
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
