<?php

declare(strict_types=1);

namespace App\Modules\Saas\Http\Controllers;

use App\Modules\Saas\Http\Resources\SaasPlatformResource;
use App\Modules\Saas\Models\SaasPlatform;
use App\Modules\Saas\Services\SaasService;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SaasPlatformController
{
    public function __construct(private readonly SaasService $saas) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100'], 'product_kind' => ['sometimes', 'string', 'max:20']]);
        $query = SaasPlatform::query()->withCount('instances');
        if ($request->filled('product_kind')) { $query->where('product_kind', (string) $request->query('product_kind')); }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') { $query->where(fn (Builder $w) => $w->where('name', 'ilike', "%$q%")->orWhere('code', 'ilike', "%$q%")); }
        return CursorPagination::respond($query, $request, ['created_at', 'name', 'code'], SaasPlatformResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $m = $this->saas->createPlatform($request->validate($this->saas->platformRules()));
        return (new SaasPlatformResource($m))->response()->setStatusCode(201);
    }

    public function show(string $id): SaasPlatformResource { return new SaasPlatformResource(SaasPlatform::query()->withCount('instances')->findOrFail($id)); }

    public function update(Request $request, string $id): SaasPlatformResource
    {
        return new SaasPlatformResource($this->saas->updatePlatform($id, $request->validate($this->saas->platformRules(true))));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['version' => ['required', 'integer']]);
        $this->saas->deletePlatform($id, (int) $d['version']);
        return response()->json(null, 204);
    }
}
