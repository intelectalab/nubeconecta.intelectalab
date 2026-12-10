<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Corrida de respaldo vista por el CLIENTE: un punto de restauración (fecha,
 * tamaño, estado) de uno de sus servicios. No expone ubicación, identificador
 * externo ni el detalle del error (datos internos de infraestructura).
 */
final class PortalBackupRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $service = $this->policy?->service;

        return [
            'id' => $this->id,
            'policy' => $this->whenLoaded('policy', fn () => $this->policy ? ['id' => $this->policy->id, 'name' => $this->policy->name] : null),
            'service' => $service ? ['id' => $service->id, 'label' => $service->label, 'code' => $service->code] : null,
            'status' => $this->status,
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'size_bytes' => $this->size_bytes === null ? null : (int) $this->size_bytes,
        ];
    }
}
