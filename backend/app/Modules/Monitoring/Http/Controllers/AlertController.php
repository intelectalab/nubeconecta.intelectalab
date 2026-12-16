<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Http\Controllers;

use App\Modules\Monitoring\Http\Resources\AlertResource;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Services\AlertService;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AlertController
{
    public function __construct(private readonly AlertService $alerts) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.type' => ['sometimes', Rule::in(Alert::TYPES)],
            'filter.severity' => ['sometimes', Rule::in(Alert::SEVERITIES)],
            'filter.status' => ['sometimes', Rule::in(Alert::STATUSES)],
            'filter.customer_id' => ['sometimes', 'uuid'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $query = Alert::query()->with(['acknowledgedBy:id,name', 'customer:id,legal_name,trade_name']);
        foreach (['type', 'severity', 'status', 'customer_id'] as $column) {
            if ($request->exists("filter.$column")) $query->where($column, $request->input("filter.$column"));
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') $query->where(fn (Builder $w) => $w->where('title', 'ilike', "%$q%"));

        return CursorPagination::respond($query, $request, ['created_at', 'severity', 'type', 'status'], AlertResource::class);
    }

    public function show(string $id): AlertResource
    {
        return new AlertResource(Alert::query()->with(['acknowledgedBy:id,name', 'customer:id,legal_name,trade_name'])->findOrFail($id));
    }

    public function acknowledge(Request $request, string $id): AlertResource
    {
        $data = $request->validate(['version' => ['sometimes', 'integer']]);
        $alert = $this->alerts->acknowledge(Alert::query()->findOrFail($id), isset($data['version']) ? (int) $data['version'] : null);

        return new AlertResource($alert->load(['acknowledgedBy:id,name', 'customer:id,legal_name,trade_name']));
    }

    public function resolve(Request $request, string $id): AlertResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'version' => ['sometimes', 'integer']]);
        $alert = $this->alerts->resolve(Alert::query()->findOrFail($id), isset($data['version']) ? (int) $data['version'] : null, $data['reason']);

        return new AlertResource($alert->load(['acknowledgedBy:id,name', 'customer:id,legal_name,trade_name']));
    }
}
