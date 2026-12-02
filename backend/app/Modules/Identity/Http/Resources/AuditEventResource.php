<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Customers\Models\AuditEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Evento de auditoría para la vista global «Actividad del sistema» (superadmin).
 * Resuelve el actor (nombre + roles) y marca las acciones privilegiadas.
 *
 * @property AuditEntry $resource
 */
final class AuditEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $e = $this->resource;
        $actor = $e->actor;

        return [
            'id' => $e->id,
            'occurred_at' => $e->occurred_at?->toIso8601String(),
            'action' => $e->action,
            'actor_type' => $e->actor_type,
            'actor' => $actor === null ? null : [
                'id' => $actor->id,
                'name' => $actor->name,
                'roles' => $actor->roles->pluck('name')->values()->all(),
            ],
            'entity_type' => $e->entity_type,
            'entity_id' => $e->entity_id,
            'customer_id' => $e->customer_id,
            'privileged' => (bool) ($e->metadata['actor_privileged'] ?? false),
        ];
    }
}
