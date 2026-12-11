<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Http\Resources\PublicSaasPlanResource;
use App\Modules\Tenancy\Models\SaasPlan;
use Illuminate\Http\JsonResponse;

/**
 * Planes públicos para la web comercial (M-TEN, F1). Sin permisos ni token:
 * límite por IP. Devuelve solo los planes públicos y activos de la operadora.
 */
final class PublicSaasPlanController
{
    public function index(): JsonResponse
    {
        $operatorId = Organization::query()->operators()->orderBy('created_at')->value('id');

        $plans = SaasPlan::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $operatorId)
            ->where('is_public', true)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('price_minor')
            ->get();

        return response()->json(['data' => PublicSaasPlanResource::collection($plans)])
            ->header('Cache-Control', 'public, max-age=300');
    }
}
