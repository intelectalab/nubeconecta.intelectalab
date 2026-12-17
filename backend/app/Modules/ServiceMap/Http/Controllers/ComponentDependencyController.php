<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Controllers;

use App\Modules\ServiceMap\Http\Resources\ComponentDependencyResource;
use App\Modules\ServiceMap\Http\Support\ServiceMapRules;
use App\Modules\ServiceMap\Models\ComponentDependency;
use App\Modules\ServiceMap\Services\ServiceMapWriter;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ComponentDependencyController
{
    public function __construct(private readonly ServiceMapWriter $writer) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.component_id' => ['sometimes', 'uuid']]);
        $query = ComponentDependency::query();
        $component = $request->input('filter.component_id');
        if (is_string($component) && $component !== '') {
            $query->where(fn ($q) => $q->where('from_component_id', $component)->orWhere('to_component_id', $component));
        }

        return CursorPagination::respond($query, $request, ['created_at', 'kind'], ComponentDependencyResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $dependency = $this->writer->createDependency($request->validate(ServiceMapRules::dependency()));

        return (new ComponentDependencyResource($dependency))->response()->setStatusCode(201);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->writer->deleteDependency($id);

        return response()->json(null, 204);
    }
}
