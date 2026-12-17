<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\ServiceMap\Http\Resources\PortalServiceMapResource;
use App\Modules\ServiceMap\Services\ServiceMapBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/v1/portal/projects (portal.service.view): el mapa visible del cliente de la sesión; uno ajeno responde 404. */
final class PortalProjectController
{
    public function __construct(private readonly ServiceMapBuilder $builder) {}

    public function index(Request $request): JsonResponse
    {
        $map = $this->builder->forCustomer(PortalCustomer::id($request), customerView: true);

        return response()->json(['data' => PortalServiceMapResource::collection($map)->resolve(), 'meta' => ['count' => count($map)]]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $row = collect($this->builder->forCustomer(PortalCustomer::id($request), customerView: true))
            ->first(fn (array $r): bool => $r['project']->id === $id);
        abort_if($row === null, 404);

        return response()->json(['data' => (new PortalServiceMapResource($row))->resolve()]);
    }
}
