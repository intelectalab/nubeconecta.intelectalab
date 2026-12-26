<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Resources;

use App\Modules\Automation\Models\Export;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Export $resource */
final class ExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->attributesToArray();
        $data['filters'] = (object) ($this->resource->filters ?? []);
        if ($this->resource->isExpired()) {
            $data['status'] = 'expired';
        }

        return $data;
    }
}
