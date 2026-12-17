<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Http\Controllers;

use App\Modules\ServiceMap\Http\Resources\ClientProjectResource;
use App\Modules\ServiceMap\Http\Support\ServiceMapRules;
use App\Modules\ServiceMap\Models\ClientProject;
use App\Modules\ServiceMap\Services\ServiceMapWriter;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ClientProjectController
{
    public function __construct(private readonly ServiceMapWriter $writer) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.customer_id' => ['sometimes', 'uuid'],
            'filter.status' => ['sometimes', Rule::in(ServiceMapRules::PROJECT_STATUSES)],
        ]);
        $query = ClientProject::query();
        foreach (['customer_id', 'status'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return CursorPagination::respond($query, $request, ['created_at', 'name', 'status'], ClientProjectResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $project = $this->writer->createProject($request->validate(ServiceMapRules::project(false)));

        return (new ClientProjectResource($project))->response()->setStatusCode(201);
    }

    public function show(string $id): ClientProjectResource
    {
        return new ClientProjectResource(ClientProject::query()->findOrFail($id));
    }

    public function update(Request $request, string $id): ClientProjectResource
    {
        return new ClientProjectResource($this->writer->updateProject($id, $request->validate(ServiceMapRules::project(true))));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['version' => ['sometimes', 'integer']]);
        $this->writer->deleteProject($id, $data['version'] ?? null);

        return response()->json(null, 204);
    }
}
