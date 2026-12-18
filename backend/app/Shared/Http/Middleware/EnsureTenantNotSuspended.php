<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * `tenant.not_suspended` (W2 / RN-TEN-009): el personal de un inquilino con la
 * cuenta `suspended` o `cancelled` recibe 423 en TODA escritura del panel, salvo
 * pagar, exportar, ver su suscripción, pedir soporte a NubeConecta y gestionar su
 * propia sesión. Lecturas, portal de clientes y organización operadora pasan.
 * El pago validado reactiva la cuenta (ActivateTenantOnInvoicePaid).
 */
final class EnsureTenantNotSuspended
{
    /** Fragmentos de nombre de ruta permitidos aunque la cuenta esté suspendida. */
    private const ALLOW_NAME = ['my-subscription', 'my-support-tickets', 'exports'];

    public function __construct(private readonly CurrentOrganization $org) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Solo escrituras.
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }
        // La gestión de la propia sesión (login/logout/mfa/clave) nunca se bloquea.
        if ($request->is('api/v1/auth/*')) {
            return $next($request);
        }
        $user = $request->user();
        // El portal de los clientes del inquilino sigue funcionando (solo gatea staff).
        if ($user === null || ($user->type ?? null) !== 'staff') {
            return $next($request);
        }
        $orgId = $this->org->idOrNull();
        if ($orgId === null) {
            return $next($request);
        }
        $row = DB::table('organizations as o')
            ->leftJoin('tenant_accounts as ta', 'ta.tenant_organization_id', '=', 'o.id')
            ->where('o.id', $orgId)
            ->first(['o.is_operator', 'ta.status']);
        // Operadora o inquilino con cuenta sana → pasa.
        if ($row === null || $row->is_operator || ! in_array($row->status, ['suspended', 'cancelled'], true)) {
            return $next($request);
        }
        $name = (string) ($request->route()?->getName() ?? '');
        foreach (self::ALLOW_NAME as $frag) {
            if (str_contains($name, $frag)) {
                return $next($request);
            }
        }

        throw new ProblemException(
            423,
            'tenant_suspended',
            'Tu cuenta está suspendida por falta de pago. Regulariza el pago para reactivarla; mientras tanto el panel es de solo lectura.',
        );
    }
}
