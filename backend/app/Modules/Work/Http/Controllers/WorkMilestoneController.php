<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Controllers;

use App\Modules\Work\Http\Resources\WorkMilestoneResource;
use App\Modules\Work\Models\WorkMilestone;
use App\Modules\Work\Models\WorkProject;
use App\Modules\Work\Services\MilestoneLifecycle;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Hitos de proyectos a medida (§30): listado y transiciones activar, entregar, aceptar con acta y descartar. */
final class WorkMilestoneController
{
    public function __construct(private readonly MilestoneLifecycle $lifecycle) {}

    public function index(Request $request, string $id): JsonResponse
    {
        if (! WorkProject::query()->whereKey($id)->exists()) {
            throw ProblemException::notFound();
        }

        return CursorPagination::respond(WorkMilestone::query()->where('work_project_id', $id), $request, ['sort_order', 'created_at', 'status'], WorkMilestoneResource::class, 'sort_order');
    }

    public function activate(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:2000'], 'version' => ['sometimes', 'integer', 'min:1']]);

        return $this->respond($this->lifecycle->activate($id, $data['reason'] ?? null, $data['version'] ?? null));
    }

    public function deliver(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['version' => ['sometimes', 'integer', 'min:1']]);

        return $this->respond($this->lifecycle->deliver($id, $data['version'] ?? null));
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'acceptance_file_id' => ['required', 'uuid'], 'accepted_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'], 'version' => ['sometimes', 'integer', 'min:1'],
        ]);

        return $this->respond($this->lifecycle->accept($id, $data['acceptance_file_id'], $data['accepted_at'] ?? null, $data['version'] ?? null));
    }

    public function skip(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:1', 'max:2000'], 'version' => ['sometimes', 'integer', 'min:1']]);

        return $this->respond($this->lifecycle->skip($id, $data['reason'], $data['version'] ?? null));
    }

    private function respond(WorkMilestone $milestone): JsonResponse
    {
        return (new WorkMilestoneResource($milestone->refresh()))->response()->setStatusCode(200);
    }
}
