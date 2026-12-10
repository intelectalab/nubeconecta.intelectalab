<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Política de respaldo vista por el CLIENTE: qué se respalda, con qué frecuencia y
 * retención, si está cifrado, quién es responsable y cuándo fue el último respaldo.
 * No expone destino/ubicación ni responsables internos (datos de infraestructura).
 */
final class PortalBackupPolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'service' => $this->whenLoaded('service', fn () => $this->service ? [
                'id' => $this->service->id,
                'label' => $this->service->label,
                'code' => $this->service->code,
            ] : null),
            'responsibility' => $this->responsibility,
            'frequency' => $this->frequency,
            'retention_days' => (int) $this->retention_days,
            'encrypted' => (bool) $this->encrypted,
            'is_active' => (bool) $this->is_active,
            'last_run' => $this->whenLoaded('latestRun', fn () => $this->latestRun ? [
                'status' => $this->latestRun->status,
                'started_at' => $this->latestRun->started_at?->toIso8601String(),
                'size_bytes' => $this->latestRun->size_bytes === null ? null : (int) $this->latestRun->size_bytes,
            ] : null),
        ];
    }
}
