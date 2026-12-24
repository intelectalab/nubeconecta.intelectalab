<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers;

use App\Modules\Services\Http\Resources\ServiceRequestResource;
use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Services\Services\CancellationService;
use App\Modules\Services\Services\PlanChangeService;
use App\Modules\Services\Services\ServiceRequestStore;
use App\Shared\Pagination\CursorPagination;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Solicitudes de los clientes en el panel: confirmar cancelaciones y resolver los cambios de plan que no salieron solos. */
final class ServiceRequestController
{
    public function __construct(
        private readonly CancellationService $cancellations,
        private readonly PlanChangeService $plans,
        private readonly ServiceRequestStore $requests,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.group' => ['sometimes', Rule::in(['attention', 'open', 'closed'])], 'filter.type' => ['sometimes', Rule::in(['plan_change', 'cancellation'])], 'filter.service_id' => ['sometimes', 'uuid']]);
        $query = ServiceRequest::query()->with(['service', 'customer', 'toPlan.product', 'fromPlan.product'])
            ->when($request->input('filter.type'), fn ($q, $v) => $q->where('type', $v))->when($request->input('filter.service_id'), fn ($q, $v) => $q->where('service_id', $v));
        match ($request->input('filter.group')) {
            'attention' => $query->whereIn('status', ['requested', 'needs_attention']),
            'open' => $query->whereIn('status', ServiceRequest::OPEN),
            'closed' => $query->whereNotIn('status', ServiceRequest::OPEN),
            default => null,
        };

        return CursorPagination::respond($query, $request, ['created_at', 'effective_on'], ServiceRequestResource::class);
    }

    public function approve(string $id): ServiceRequestResource
    {
        return $this->respond($this->cancellations->approve($this->find($id)));
    }

    /** Con la respuesta que leerá el cliente. En un cambio de plan pagado, la devolución la decide Finanzas aparte. */
    public function reject(Request $request, string $id): ServiceRequestResource
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:3', 'max:1000']])['note'];
        $item = $this->find($id);

        return $this->respond($item->type === 'cancellation' ? $this->cancellations->reject($item, $note)
            : $this->requests->move($item, 'rejected', ['resolution_note' => $note, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]));
    }

    public function retry(string $id): ServiceRequestResource
    {
        $item = $this->planChange($id);
        $this->plans->start($item);

        return $this->respond($item);
    }

    /** Ya lo cambiaron a mano en el proveedor. */
    public function complete(string $id): ServiceRequestResource
    {
        return $this->respond($this->plans->complete($this->planChange($id)));
    }

    private function planChange(string $id): ServiceRequest
    {
        $item = $this->find($id);
        if ($item->type !== 'plan_change' || $item->status !== 'needs_attention') {
            throw new ProblemException(409, 'invalid_transition', 'Este cambio de plan no está esperando atención.', ['status' => $item->status]);
        }

        return $item;
    }

    private function find(string $id): ServiceRequest
    {
        return ServiceRequest::query()->findOrFail($id);
    }

    private function respond(ServiceRequest $item): ServiceRequestResource
    {
        return new ServiceRequestResource($item->refresh()->load(['service', 'customer', 'toPlan.product', 'fromPlan.product']));
    }
}
