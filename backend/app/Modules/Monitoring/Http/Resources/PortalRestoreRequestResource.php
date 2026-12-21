<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Solicitud de restauración vista por el CLIENTE en el portal (P3). Lista blanca:
 * nunca expone campos internos del operador (`requested_by`, `hosting_account_id`,
 * `execution_mode`, `result_notes`), a diferencia del recurso del panel.
 */
final class PortalRestoreRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'service_id' => $this->service_id,
            'target_kind' => $this->target_kind,
            'target_name' => $this->target_name,
            'restore_point_at' => $this->restore_point_at?->toIso8601String(),
            'requested_via' => $this->requested_via,
            'overwrite_confirmed' => (bool) $this->overwrite_confirmed,
            'status' => $this->status,
            'ticket_id' => $this->ticket_id,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'service' => $this->whenLoaded('service', fn () => $this->service ? ['id' => $this->service->id, 'label' => $this->service->label, 'code' => $this->service->code] : null),
            'ticket' => $this->whenLoaded('ticket', fn () => $this->ticket ? ['id' => $this->ticket->id, 'number' => $this->ticket->number, 'status' => $this->ticket->status] : null),
            'version' => (int) $this->version,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
