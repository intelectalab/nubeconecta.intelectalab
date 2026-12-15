<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Models\Organization;
use App\Modules\Monitoring\Models\Incident;
use Illuminate\Http\JsonResponse;

/**
 * Estado público de la plataforma para la web comercial (M-TEN, F1). Sin token:
 * límite por IP. Resume si hay incidentes públicos abiertos de la operadora.
 */
final class PublicPlatformStatusController
{
    public function show(): JsonResponse
    {
        $operatorId = Organization::query()->operators()->orderBy('created_at')->value('id');

        $incidents = Incident::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $operatorId)
            ->where('is_public', true)
            ->whereIn('status', ['open', 'monitoring'])
            ->orderByDesc('started_at')
            ->limit(20)
            ->get(['title', 'severity', 'status', 'public_summary', 'started_at']);

        $status = 'operational';
        if ($incidents->contains(fn (Incident $i): bool => in_array($i->severity, ['critical', 'high'], true))) {
            $status = 'major_outage';
        } elseif ($incidents->isNotEmpty()) {
            $status = 'degraded';
        }

        return response()->json([
            'data' => [
                'status' => $status,
                'incidents' => $incidents->map(fn (Incident $i): array => [
                    'title' => $i->title,
                    'severity' => $i->severity,
                    'status' => $i->status,
                    'summary' => $i->public_summary,
                    'started_at' => optional($i->started_at)->toIso8601String(),
                ])->all(),
            ],
        ])->header('Cache-Control', 'public, max-age=60');
    }
}
