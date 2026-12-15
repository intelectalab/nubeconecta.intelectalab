<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token de servicio de la web comercial (M-TEN): protege los endpoints públicos
 * que escriben (registro y verificación de subdominio). Es un token Sanctum con
 * la habilidad `saas:signup`, emitido con `tenancy:create-web-token`. Fija la
 * organización operadora del token para que la solicitud quede aislada en ella.
 *
 * Las rutas públicas abiertas (planes, verificación de correo, tipo de cambio,
 * estado) NO usan este middleware: su límite es el throttle por IP.
 */
final class AuthenticateSaasService
{
    public const ABILITY = 'saas:signup';

    public function __construct(private readonly CurrentOrganization $organization) {}

    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();
        $token = $plain !== '' ? PersonalAccessToken::findToken($plain) : null;

        $expired = $token !== null && $token->expires_at !== null && $token->expires_at->isPast();
        if ($token === null || $expired || ! $token->can(self::ABILITY)) {
            throw new ProblemException(401, 'unauthenticated', 'Token de servicio inválido, vencido o sin la habilidad requerida.', [], ['WWW-Authenticate' => 'Bearer']);
        }

        $this->organization->set($token->organization_id);

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->save();
        }

        return $next($request);
    }
}
