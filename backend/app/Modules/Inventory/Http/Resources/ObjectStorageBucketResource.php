<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Resources;

use App\Modules\Inventory\Models\ObjectStorageBucket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Representación administrativa de un bucket de almacenamiento de objetos (historia 526). */
final class ObjectStorageBucketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var ObjectStorageBucket $b */
        $b = $this->resource;
        $quota = (int) ($b->quota_bytes ?? 0);
        $percent = $quota > 0 ? (int) floor($b->used_bytes / $quota * 100) : null;

        return [
            'id' => $b->id,
            'resource_id' => $b->resource_id,
            'bucket_name' => $b->bucket_name,
            'region' => $b->region,
            'quota_bytes' => $b->quota_bytes,
            'used_bytes' => $b->used_bytes,
            'object_count' => $b->object_count,
            'usage_percent' => $percent,
            'immutable_days' => $b->immutable_days,
            'egress_policy' => $b->egress_policy,
            'usage_synced_at' => $b->usage_synced_at,
            'version' => $b->version,
            'resource' => $this->whenLoaded('resource', fn () => $b->resource ? [
                'id' => $b->resource->id,
                'name' => $b->resource->name,
                'external_id' => $b->resource->external_id,
                'status' => $b->resource->status,
                'provider_account_id' => $b->resource->provider_account_id,
                'sync_mode' => $b->resource->sync_mode,
                'last_synced_at' => $b->resource->last_synced_at,
            ] : null),
        ];
    }
}
