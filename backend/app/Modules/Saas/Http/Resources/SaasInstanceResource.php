<?php

declare(strict_types=1);

namespace App\Modules\Saas\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SaasInstanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'saas_platform_id' => $this->saas_platform_id, 'service_id' => $this->service_id,
            'customer_id' => $this->customer_id, 'resource_id' => $this->resource_id, 'product_kind' => $this->product_kind,
            'url' => $this->url, 'domain_id' => $this->domain_id, 'server_id' => $this->server_id, 'hosting_account_id' => $this->hosting_account_id,
            'app_version' => $this->app_version, 'institution' => $this->institution,
            'users_limit' => $this->users_limit, 'users_active' => $this->users_active,
            'storage_limit_mb' => $this->storage_limit_mb, 'storage_used_mb' => $this->storage_used_mb,
            'plugins' => $this->plugins ?? [], 'renewal_date' => $this->renewal_date?->format('Y-m-d'),
            'status' => $this->status, 'last_synced_at' => $this->last_synced_at,
            'version' => (int) $this->version,
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
