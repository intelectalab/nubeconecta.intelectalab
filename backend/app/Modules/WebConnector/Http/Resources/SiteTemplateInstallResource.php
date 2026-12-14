<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SiteTemplateInstallResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'brand_id' => $this->brand_id,
            'brand_name' => $this->whenLoaded('brand', fn () => $this->brand?->name),
            'site_template_version_id' => $this->site_template_version_id,
            'template_name' => $this->whenLoaded('templateVersion', fn () => $this->templateVersion?->template?->name),
            'version_label' => $this->whenLoaded('templateVersion', fn () => $this->templateVersion?->version_label),
            'published_url' => $this->published_url,
            'brand_theme_version_id' => $this->brand_theme_version_id,
            'status' => $this->status,
            'preview_url' => $this->preview_url,
            'steps' => $this->steps ?: [],
            'attempts' => (int) $this->attempts,
            'error_message' => $this->error_message,
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'version' => (int) $this->version,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
