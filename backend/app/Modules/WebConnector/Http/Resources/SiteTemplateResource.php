<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SiteTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'segment' => $this->segment,
            'description' => $this->description,
            'preview_file_id' => $this->preview_file_id,
            'status' => $this->status,
            'sort_order' => (int) $this->sort_order,
            'versions_count' => $this->whenCounted('versions'),
            'versions' => $this->whenLoaded('versions', fn () => $this->versions->map(fn ($v) => [
                'id' => $v->id,
                'version_label' => $v->version_label,
                'manifest' => $v->manifest ?: new \stdClass,
                'package_file_id' => $v->package_file_id,
                'changelog' => $v->changelog,
                'status' => $v->status,
                'published_at' => $v->published_at?->toIso8601String(),
                'version' => (int) $v->version,
            ])->all()),
            'version' => (int) $this->version,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
