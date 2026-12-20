<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Shared\Http\Problem\ProblemException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seguro por defecto para la API pública (feature api_access). Cuando la petición
 * se autentica con un token bearer (no la cookie de las SPA), el token SOLO puede
 * llegar a una lista blanca de endpoints de lectura de la propia organización (y el
 * alta de tickets), y solo si tiene el alcance correspondiente. Cualquier otra ruta
 * —escrituras, ajustes, bóveda, etc.— responde 403, aunque el usuario dueño del token
 * tuviera permiso por cookie. Las peticiones por cookie (TransientToken) no se tocan.
 */
final class EnforceApiTokenAbilities
{
    /** Nombre de ruta (sin el prefijo api.v1.) → alcance requerido del token. */
    private const ALLOW = [
        'admin.services.index' => 'services:read',
        'admin.services.show' => 'services:read',
        'admin.services.summary' => 'services:read',
        'admin.domains.index' => 'domains:read',
        'admin.domains.show' => 'domains:read',
        'admin.domains.summary' => 'domains:read',
        'admin.domains.contacts.index' => 'domains:read',
        'admin.invoices.index' => 'invoices:read',
        'admin.invoices.show' => 'invoices:read',
        'admin.invoices.summary' => 'invoices:read',
        'admin.invoices.document' => 'invoices:read',
        'admin.tickets.index' => 'tickets:read',
        'admin.tickets.show' => 'tickets:read',
        'admin.tickets.summary' => 'tickets:read',
        'admin.tickets.store' => 'tickets:write',
        'admin.tickets.messages.store' => 'tickets:write',
    ];

    /** Los alcances que un token puede declarar (docs/01: personal_access_tokens.abilities). */
    public const ABILITIES = ['services:read', 'domains:read', 'invoices:read', 'tickets:read', 'tickets:write'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        // Solo aplica a autenticación por token real; la cookie de las SPA usa TransientToken.
        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $name = (string) ($request->route()?->getName() ?? '');
        $short = Str::after($name, 'api.v1.');
        $ability = self::ALLOW[$short] ?? null;

        if ($ability === null) {
            throw new ProblemException(403, 'token_endpoint_not_allowed', 'Este endpoint no está disponible para los tokens de API.');
        }
        if (! $token->can($ability)) {
            throw new ProblemException(403, 'token_missing_ability', 'El token de API no tiene el alcance requerido para esta operación.', ['ability' => $ability]);
        }

        return $next($request);
    }
}
