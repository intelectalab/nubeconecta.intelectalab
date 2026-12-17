<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Resource de PANEL de un componente (incluye notas internas y vínculos a proveedor/recurso). */
final class ProjectComponentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_project_id' => $this->client_project_id,
            'kind' => $this->kind,
            'public_label' => $this->public_label,
            'internal_name' => $this->internal_name,
            'environment' => $this->environment,
            'visible_to_customer' => (bool) $this->visible_to_customer,
            'sync_mode' => $this->sync_mode,
            'last_reviewed_at' => $this->last_reviewed_at,
            'resource_id' => $this->resource_id,
            'provider_account_id' => $this->provider_account_id,
            'service_id' => $this->service_id,
            'usage_info' => $this->usage_info,
            'notes_internal' => $this->notes_internal,
            'sort_order' => $this->sort_order,
            'version' => $this->version,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
