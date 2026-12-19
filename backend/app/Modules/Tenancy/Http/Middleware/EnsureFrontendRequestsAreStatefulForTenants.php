<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\Support\TenantStatefulDomains;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/**
 * Sanctum stateful dinámico (W6): además de `sanctum.stateful`, una petición del dominio
 * propio ACTIVO de un inquilino también usa la sesión por cookie. La rama dinámica exige
 * mismo origen estricto (Referer/Origin == Host de la petición).
 */
final class EnsureFrontendRequestsAreStatefulForTenants extends EnsureFrontendRequestsAreStateful
{
    public static function fromFrontend($request): bool
    {
        if (parent::fromFrontend($request)) {
            return true;
        }

        $source = $request->headers->get('referer') ?: $request->headers->get('origin');
        if (! is_string($source) || $source === '') {
            return false;
        }

        $parts = parse_url($source);
        if ($parts === false || ! isset($parts['host'], $parts['scheme'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower($parts['host']);
        if (! preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/', $host)) {
            return false;
        }

        // Mismo origen estricto: el Referer/Origin debe apuntar al host que atiende la petición.
        if ($host !== strtolower($request->getHost())) {
            return false;
        }

        return TenantStatefulDomains::isStateful($host);
    }
}
