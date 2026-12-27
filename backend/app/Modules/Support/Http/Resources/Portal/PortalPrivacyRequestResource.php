<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Resources\Portal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Solicitud ARCO (Ley 29733) vista por el titular en el portal. No expone datos
 * internos (verificador de identidad, ticket interno ni archivos del staff);
 * sí el estado, el plazo legal y el resumen de la respuesta cuando ya se emitió.
 */
final class PortalPrivacyRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'request_type' => $this->request_type,
            'status' => $this->status,
            'requester_name' => $this->requester_name,
            'requester_email' => $this->requester_email,
            'detail' => $this->detail,
            'received_at' => $this->received_at,
            'due_at' => $this->due_at,
            'identity_verified' => $this->identity_verified_at !== null,
            'answered_at' => $this->answered_at,
            'response_summary' => $this->response_summary,
        ];
    }
}
