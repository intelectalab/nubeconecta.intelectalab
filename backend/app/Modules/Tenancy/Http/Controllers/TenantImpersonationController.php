<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Models\Organization;
use App\Shared\Audit\AuditLogger;
use App\Shared\Authorization\TenantImpersonationState;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Entrar a ver el tenant" (tenancy.tenant.impersonate): el superadmin de la
 * operadora activa sobre su propia sesión una vista de SOLO LECTURA del panel
 * de un inquilino. No crea sesiones del inquilino ni toca credenciales; el
 * middleware ApplyTenantImpersonation fija la organización del inquilino y
 * bloquea toda escritura mientras dura. Auditado al entrar y al salir.
 */
final class TenantImpersonationController
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** POST /admin/tenancy/tenants/{id}/impersonation: inicia la vista del inquilino. */
    public function start(Request $request, string $id): JsonResponse
    {
        $org = Organization::query()->where('is_operator', false)->findOrFail($id);
        if ($org->kind !== 'tenant') {
            throw ProblemException::forbidden('Solo se puede ver un inquilino.');
        }

        $state = TenantImpersonationState::start($request->session(), (string) $org->id);
        $this->audit->record('tenant.impersonation_started', 'organization', (string) $org->id, null, null, ['expires_at' => $state['expires_at']]);

        return response()->json(['data' => [
            'organization_id' => $org->id,
            'name' => $org->name,
            'expires_at' => $state['expires_at'],
        ]]);
    }

    /** DELETE /admin/tenancy/impersonation: termina la vista (salir siempre se puede). */
    public function stop(Request $request): Response
    {
        $state = TenantImpersonationState::stop($request->session());
        if ($state !== null) {
            $this->audit->record('tenant.impersonation_ended', 'organization', $state['organization_id'], null, null, []);
        }

        return response()->noContent();
    }
}
