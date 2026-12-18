<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use App\Shared\Authorization\TenantImpersonationState;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Entrar a ver el tenant" (solo lectura). Va en hub.auth DESPUÉS de
 * session.active (que valida la sesión del operador en SU organización): si el
 * superadmin tiene una vista de inquilino activa, fija la organización del
 * inquilino para el resto de la petición y BLOQUEA toda escritura. Al salir
 * (ruta stop) no se aplica el override, para poder limpiar la sesión.
 *
 * Seguridad: solo con el permiso tenancy.tenant.impersonate (superadmin; admin
 * lo tiene denegado por tenancy.tenant.*). El destino debe ser un inquilino
 * (organizations.kind = tenant), nunca la operadora ni otra operadora.
 */
final class ApplyTenantImpersonation
{
    /** Métodos de solo lectura permitidos durante la vista. */
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->type !== 'staff') {
            return $next($request);
        }

        // La vista de inquilino vive en la sesión: sin sesión (p. ej. una petición por
        // token, no del SPA) no puede haber vista activa. Se guarda como EnsureActiveSession
        // para no lanzar "Session store not set" al leer la sesión que no existe.
        if (! $request->hasSession()) {
            return $next($request);
        }

        $state = TenantImpersonationState::current($request->session());
        if ($state === null) {
            return $next($request);
        }

        // Salir siempre se puede: no se aplica el override en la ruta de fin
        // (el nombre lleva el prefijo del grupo api, p. ej. api.v1.admin.tenancy.…).
        if ($request->routeIs('*admin.tenancy.impersonation.stop')) {
            return $next($request);
        }

        // Defensa en profundidad: si el usuario ya no tiene el permiso (revocado
        // a mitad de sesión), se cancela la vista y se sigue como operador.
        if (! in_array('tenancy.tenant.impersonate', $user->permissionCodes(), true)) {
            TenantImpersonationState::stop($request->session());

            return $next($request);
        }

        // El destino debe seguir siendo un inquilino válido.
        $org = DB::table('organizations')->where('id', $state['organization_id'])->whereNull('deleted_at')->first(['id', 'kind']);
        if ($org === null || $org->kind !== 'tenant') {
            TenantImpersonationState::stop($request->session());

            return $next($request);
        }

        // Solo lectura: cualquier escritura durante la vista se rechaza.
        if (! in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            throw new ProblemException(403, 'tenant_impersonation_read_only', 'Está viendo a un inquilino en modo solo lectura. Salga de la vista para hacer cambios.');
        }

        $this->current->set((string) $org->id);

        return $next($request);
    }
}
