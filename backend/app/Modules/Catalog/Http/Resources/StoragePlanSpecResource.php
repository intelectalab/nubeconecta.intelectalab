<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Resources;

use App\Modules\Catalog\Models\StoragePlanSpec;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Representación administrativa de una ficha de plan de almacenamiento de objetos (historia 526). */
final class StoragePlanSpecResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var StoragePlanSpec $spec */
        $spec = $this->resource;

        return [
            'id' => $spec->id, 'product_id' => $spec->product_id, 'quota_gb' => $spec->quota_gb,
            'max_objects' => $spec->max_objects, 'egress_policy' => $spec->egress_policy,
            'egress_included_gb' => $spec->egress_included_gb, 'immutable_days' => $spec->immutable_days,
            'min_storage_days' => $spec->min_storage_days, 'region' => $spec->region,
            'provider_id' => $spec->provider_id, 'provider_plan_ref' => $spec->provider_plan_ref, 'version' => $spec->version,
        ];
    }
}
