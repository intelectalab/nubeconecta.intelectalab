<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Resources\Portal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PortalTicketResource extends JsonResource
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'resolved_at' => $this->resolved_at,
            'closed_at' => $this->closed_at,
            // Compromiso de atención (SLA) visible para el cliente; null si el ticket no tiene política.
            'sla' => $this->sla_policy_id ? [
                'first_response_due_at' => $this->first_response_due_at,
                'first_responded_at' => $this->first_responded_at,
                'resolution_due_at' => $this->resolution_due_at,
                'breached' => (bool) $this->sla_breached,
            ] : null,
            'messages' => $this->whenLoaded('messages', fn ($messages) => PortalTicketMessageResource::collection($messages->where('is_internal', false))),
            // Solo adjuntos visibles para el cliente; nunca los internos del staff.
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
