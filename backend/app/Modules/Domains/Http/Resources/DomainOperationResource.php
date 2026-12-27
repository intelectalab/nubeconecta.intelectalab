<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Resources;

use App\Modules\Domains\Models\DomainOperation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Recurso de PANEL de una operación de dominio (contrato `DomainOperation`).
 * No expone `idempotency_key` ni `confirmation_token_hash`.
 *
 * @mixin DomainOperation
 */
final class DomainOperationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $iso = static fn ($d): ?string => $d?->toIso8601String();

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'domain_id' => $this->domain_id,
            'type' => $this->type,
            'status' => $this->status,
            'payload' => $this->payload,
            'requested_by_user_id' => $this->requested_by_user_id,
            'requested_by_contact_id' => $this->requested_by_contact_id,
            'confirmation_expires_at' => $iso($this->confirmation_expires_at),
            'email_confirmed_at' => $iso($this->email_confirmed_at),
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $iso($this->reviewed_at),
            'sent_at' => $iso($this->sent_at),
            'completed_at' => $iso($this->completed_at),
            'rejection_reason' => $this->rejection_reason,
            'one_time_link_id' => $this->one_time_link_id,
            'task_id' => $this->task_id,
            'version' => $this->version,
            'created_at' => $iso($this->created_at),
            'updated_at' => $iso($this->updated_at),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
        ];
    }
}
