<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TenantDomain
 */
final class TenantDomainResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $custom = in_array($this->kind, ['custom_portal', 'custom_panel', 'custom_site'], true);

        return [
            'id' => $this->id,
            'hostname' => $this->hostname,
            'kind' => $this->kind,
            'status' => $this->status,
            'ssl_status' => $this->ssl_status,
            'verified_at' => $this->verified_at,
            'ssl_expires_at' => $this->ssl_expires_at,
            'failure_reason' => $this->failure_reason,
            'last_checked_at' => $this->last_checked_at,
            'created_at' => $this->created_at,
            // Instrucciones de DNS que el inquilino debe crear para verificar su dominio propio.
            'dns_records' => $custom ? [
                ['type' => 'CNAME', 'name' => $this->hostname, 'value' => $this->dns_target],
                ['type' => 'TXT', 'name' => $this->hostname, 'value' => 'nubeconecta-verify='.$this->verification_token],
            ] : [],
        ];
    }
}
