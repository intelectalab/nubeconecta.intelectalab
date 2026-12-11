<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantBillingService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;

/**
 * El operador fuerza el alta de la suscripción de facturación de un inquilino
 * (M-TEN, Fase 2): crea cliente + servicio recurrente + primera factura. Vive en
 * el grupo `operator` + permiso tenancy.tenant.update. Idempotente.
 */
final class TenantSubscriptionController
{
    public function __construct(private readonly TenantBillingService $billing) {}

    /** POST /admin/tenancy/tenants/{id}/subscribe — {id} = organización del inquilino. */
    public function store(string $id): JsonResponse
    {
        $account = TenantAccount::query()->where('tenant_organization_id', $id)->first();
        if ($account === null) {
            throw ProblemException::notFound();
        }

        $result = $this->billing->subscribe($account);

        return response()->json(['data' => [
            'tenant_account_id' => $account->id,
            'service_id' => $result['service']->id,
            'invoice' => $result['invoice'] === null ? null : [
                'id' => $result['invoice']->id,
                'number' => $result['invoice']->fullNumber(),
                'status' => $result['invoice']->status,
                'total_minor' => $result['invoice']->total_minor,
                'balance_minor' => $result['invoice']->balance_minor,
                'currency' => trim((string) $result['invoice']->currency),
            ],
        ]], 201);
    }
}
