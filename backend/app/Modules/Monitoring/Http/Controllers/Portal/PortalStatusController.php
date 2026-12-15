<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Controllers\Portal;

use App\Modules\Monitoring\Models\Incident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Estado del servicio para el cliente (portal.service.view). Usa el scope de organización
 * normal: solo ve incidentes públicos de su proveedor. Solo columnas públicas; nunca
 * causa raíz, notas internas, responsable ni problema asociado.
 */
final class PortalStatusController
{
    public function show(Request $request): JsonResponse
    {
        $incidents = Incident::query()
            ->where('is_public', true)
            ->whereIn('status', ['open', 'monitoring'])
            ->orderByDesc('started_at')
            ->limit(50)
            ->get(['title', 'severity', 'status', 'public_summary', 'started_at']);

        $map = fn (Incident $i): array => [
            'title' => $i->title,
            'severity' => $i->severity,
            'status' => $i->status,
            'summary' => $i->public_summary,
            'started_at' => optional($i->started_at)->toIso8601String(),
        ];

        [$scheduled, $active] = $incidents->partition(fn (Incident $i): bool => $i->started_at !== null && $i->started_at->isFuture());

        $status = 'operational';
        if ($active->contains(fn (Incident $i): bool => in_array($i->severity, ['critical', 'high'], true))) {
            $status = 'major_outage';
        } elseif ($active->isNotEmpty()) {
            $status = 'degraded';
        }

        return response()->json([
            'data' => [
                'status' => $status,
                'active' => $active->map($map)->values()->all(),
                'scheduled' => $scheduled->map($map)->values()->all(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
