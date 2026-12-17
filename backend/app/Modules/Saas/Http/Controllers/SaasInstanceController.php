<?php

declare(strict_types=1);

namespace App\Modules\Saas\Http\Controllers;

use App\Modules\Saas\Http\Resources\SaasInstanceResource;
use App\Modules\Saas\Models\SaasInstance;
use App\Modules\Saas\Services\SaasService;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SaasInstanceController
{
    public function __construct(private readonly SaasService $saas) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100'], 'saas_platform_id' => ['sometimes', 'uuid'], 'customer_id' => ['sometimes', 'uuid']]);
        $query = SaasInstance::query();
        foreach (['saas_platform_id', 'customer_id'] as $f) { if ($request->filled($f)) { $query->where($f, (string) $request->query($f)); } }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') { $query->where(fn (Builder $w) => $w->where('url', 'ilike', "%$q%")->orWhere('institution', 'ilike', "%$q%")); }
        return CursorPagination::respond($query, $request, ['created_at', 'renewal_date', 'institution'], SaasInstanceResource::class);
    }

    /** Instancias que superan el límite de usuarios o de almacenamiento de su plan. */
    public function overLimit(Request $request): JsonResponse
    {
        $query = SaasInstance::query()->where(fn (Builder $w) => $w
            ->whereRaw('users_limit IS NOT NULL AND users_active > users_limit')
            ->orWhereRaw('storage_limit_mb IS NOT NULL AND storage_used_mb > storage_limit_mb'));
        return CursorPagination::respond($query, $request, ['created_at', 'renewal_date'], SaasInstanceResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $m = $this->saas->createInstance($request->validate($this->saas->instanceRules()));
        return (new SaasInstanceResource($m))->response()->setStatusCode(201);
    }

    public function show(string $id): SaasInstanceResource { return new SaasInstanceResource(SaasInstance::query()->findOrFail($id)); }

    public function update(Request $request, string $id): SaasInstanceResource
    {
        return new SaasInstanceResource($this->saas->updateInstance($id, $request->validate($this->saas->instanceRules(true))));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['version' => ['required', 'integer']]);
        $this->saas->deleteInstance($id, (int) $d['version']);
        return response()->json(null, 204);
    }
}
