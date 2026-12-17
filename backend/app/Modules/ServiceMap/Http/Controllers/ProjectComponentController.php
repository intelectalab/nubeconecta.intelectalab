<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Controllers;

use App\Modules\ServiceMap\Http\Resources\ComponentMetricResource;
use App\Modules\ServiceMap\Http\Resources\ProjectComponentResource;
use App\Modules\ServiceMap\Http\Support\ServiceMapRules;
use App\Modules\ServiceMap\Models\ComponentMetric;
use App\Modules\ServiceMap\Models\ProjectComponent;
use App\Modules\ServiceMap\Services\ServiceMapWriter;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ProjectComponentController
{
    public function __construct(private readonly ServiceMapWriter $writer) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.client_project_id' => ['sometimes', 'uuid'],
            'filter.kind' => ['sometimes', Rule::in(ServiceMapRules::KINDS)],
        ]);
        $query = ProjectComponent::query();
        foreach (['client_project_id', 'kind'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return CursorPagination::respond($query, $request, ['sort_order', 'created_at', 'public_label', 'kind'], ProjectComponentResource::class, 'sort_order');
    }

    public function store(Request $request): JsonResponse
    {
        $component = $this->writer->createComponent($request->validate(ServiceMapRules::component(false)));

        return (new ProjectComponentResource($component))->response()->setStatusCode(201);
    }

    public function show(string $id): ProjectComponentResource
    {
        return new ProjectComponentResource(ProjectComponent::query()->findOrFail($id));
    }

    public function update(Request $request, string $id): ProjectComponentResource
    {
        return new ProjectComponentResource($this->writer->updateComponent($id, $request->validate(ServiceMapRules::component(true))));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['version' => ['sometimes', 'integer']]);
        $this->writer->deleteComponent($id, $data['version'] ?? null);

        return response()->json(null, 204);
    }

    public function metrics(Request $request, string $id): JsonResponse
    {
        $component = ProjectComponent::query()->findOrFail($id);

        return CursorPagination::respond(ComponentMetric::query()->where('project_component_id', $component->id), $request, ['measured_at', 'metric'], ComponentMetricResource::class, '-measured_at');
    }

    public function recordMetric(Request $request, string $id): JsonResponse
    {
        $metric = $this->writer->recordMetric($id, $request->validate(ServiceMapRules::metric()));

        return (new ComponentMetricResource($metric))->response()->setStatusCode(201);
    }
}
