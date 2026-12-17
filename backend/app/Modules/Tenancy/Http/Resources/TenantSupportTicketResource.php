<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Resources;

use App\Modules\Support\Http\Resources\TicketMessageResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ticket del inquilino con NubeConecta (P-TEN-06). Expone solo lo que el proveedor
 * debe ver: estado, prioridad, vencimientos del SLA y los mensajes públicos. Nunca
 * notas internas, departamento, responsable ni datos internos del operador (RN-TEN-018).
 */
final class TenantSupportTicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'type' => $this->type,
            'status' => $this->status,
            'priority' => $this->priority,
            'subject' => $this->subject,
            'first_response_due_at' => $this->first_response_due_at,
            'resolution_due_at' => $this->resolution_due_at,
            'resolved_at' => $this->resolved_at,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'messages' => TicketMessageResource::collection($this->whenLoaded('messages')),
            // Solo adjuntos visibles para el proveedor; nunca los internos del operador.
            'attachments' => $this->whenLoaded('attachments', fn ($files) => $files
                ->where('visibility', 'customer')
                ->values()
                ->map(fn ($file) => [
                    'id' => $file->id,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size_bytes' => $file->size_bytes,
                    'created_at' => $file->created_at,
                ])),
        ];
    }
}
