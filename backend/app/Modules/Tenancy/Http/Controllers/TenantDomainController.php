<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Http\Requests\TenantDomainStoreRequest;
use App\Modules\Tenancy\Http\Resources\TenantDomainResource;
use App\Modules\Tenancy\Services\TenantDomainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Dominios propios del inquilino (M-TEN, W6). Autoservicio del staff del inquilino
 * (no del operador): la cuenta se resuelve por la organización de la sesión, así que
 * un inquilino nunca ve ni toca los dominios de otro. El alta exige la función
 * `custom_portal_domain` (middleware `feature`); el listado y la baja, el permiso.
 */
final class TenantDomainController
{
    public function __construct(private readonly TenantDomainService $service) {}

    public function index(): AnonymousResourceCollection
    {
        $account = $this->service->resolveAccountOrFail();

        return TenantDomainResource::collection($this->service->listForAccount($account));
    }

    public function store(TenantDomainStoreRequest $request): JsonResponse
    {
        $account = $this->service->resolveAccountOrFail();
        $domain = $this->service->create($account, (string) $request->input('hostname'), (string) $request->input('kind'));

        return (new TenantDomainResource($domain))->response()->setStatusCode(201);
    }

    public function verify(string $id): TenantDomainResource
    {
        $account = $this->service->resolveAccountOrFail();

        return new TenantDomainResource($this->service->requestVerification($account, $id));
    }

    public function destroy(string $id): JsonResponse
    {
        $account = $this->service->resolveAccountOrFail();
        $this->service->remove($account, $id);

        return response()->json(null, 204);
    }
}
