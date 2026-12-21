<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Resources;

use App\Modules\WebConnector\Models\SiteCodeBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SiteCodeBlock */
final class SiteCodeBlockResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
            'placement' => $this->placement,
            'position' => $this->position,
            'code' => $this->code,
            'is_active' => $this->is_active,
            'version' => $this->version,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
