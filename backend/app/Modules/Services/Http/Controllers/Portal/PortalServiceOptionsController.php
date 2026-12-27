<?php

declare(strict_types=1);

namespace App\Modules\Services\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Services\Http\Resources\PortalServiceRequestResource;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Services\Services\CancellationService;
use App\Modules\Services\Services\EarlyRenewalService;
use App\Modules\Services\Services\PlanChangeService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lo que el cliente puede hacer con un servicio suyo: cambiar de plan, renovar o cancelar. Lo ajeno responde 404. */
final class PortalServiceOptionsController
{
    public function __construct(
        private readonly PlanChangeService $plans,
        private readonly EarlyRenewalService $renewals,
        private readonly CancellationService $cancellations,
    ) {}

    public function show(Request $request, string $id): JsonResponse
    {
        $service = $this->own($request, $id);
        $history = ServiceRequest::query()->with(['toPlan.product', 'fromPlan.product'])->where('service_id', $service->id)->orderByDesc('created_at')->limit(10)->get();

        return response()->json(['data' => [
            'plan_change' => $this->plans->options($service), 'renewal' => $this->renewals->options($service), 'cancellation' => $this->cancellations->options($service),
            'requests' => PortalServiceRequestResource::collection($history),
        ]])->header('Cache-Control', 'no-store');
    }

    public function changePlan(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'uuid'], 'expected_total_minor' => ['required', 'integer', 'min:0']]);
        $result = $this->plans->request($this->own($request, $id), $data['plan_id'], (int) $data['expected_total_minor'], (string) $request->header('Idempotency-Key'), $request->user()?->email);

        return response()->json(['data' => ['request' => new PortalServiceRequestResource($result['request']->load(['toPlan.product', 'fromPlan.product'])), 'redirect_url' => $result['redirect_url']]], 201);
    }

    public function renew(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['expected_total_minor' => ['required', 'integer', 'min:1']]);

        return response()->json(['data' => ['redirect_url' => $this->renewals->pay($this->own($request, $id), (int) $data['expected_total_minor'], (string) $request->header('Idempotency-Key'), $request->user()?->email)]], 201);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['when' => ['required', Rule::in(['end_of_period', 'immediate'])], 'reason' => ['required', 'string', 'min:3', 'max:1000']]);

        return response()->json(['data' => new PortalServiceRequestResource($this->cancellations->request($this->own($request, $id), $data['when'], $data['reason']))], 201);
    }

    /** Anular una solicitud propia que aún no se aplicó. */
    public function withdraw(Request $request, string $id, string $item): JsonResponse
    {
        $found = ServiceRequest::query()->where('service_id', $this->own($request, $id)->id)->find($item) ?? throw ProblemException::notFound();
        $found = $found->type === 'cancellation' ? $this->cancellations->withdraw($found) : $this->plans->cancel($found);

        return response()->json(['data' => new PortalServiceRequestResource($found->load(['toPlan.product', 'fromPlan.product']))]);
    }

    private function own(Request $request, string $id): Service
    {
        return Service::query()->with(['product', 'plan'])->where('customer_id', PortalCustomer::id($request))->findOrFail($id);
    }
}
