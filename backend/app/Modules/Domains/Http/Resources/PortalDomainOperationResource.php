<?php

declare(strict_types=1);

namespace App\Modules\Domains\Http\Resources;

use App\Modules\Domains\Models\DomainOperation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Recurso de PORTAL de una operación de dominio: lista blanca. Nunca expone datos
 * internos (revisor, tarea, enlace, clave de idempotencia ni token de confirmación).
 *
 * @mixin DomainOperation
 */
final class PortalDomainOperationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $iso = static fn ($d): ?string => $d?->toIso8601String();

        return [
            'id' => $this->id,
            'domain_id' => $this->domain_id,
            'type' => $this->type,
            'status' => $this->status,
            'confirmation_expires_at' => $iso($this->confirmation_expires_at),
            'email_confirmed_at' => $iso($this->email_confirmed_at),
            'sent_at' => $iso($this->sent_at),
            'completed_at' => $iso($this->completed_at),
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $iso($this->created_at),
        ];
    }
}
