<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Shared\Organization\TenantFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:<codigo>`: exige que el plan (o un complemento activo) del inquilino de
 * la sesión incluya la función (RN-TEN-013). Sin ella → 403 `feature_not_in_plan`.
 * La operadora siempre pasa. Va DESPUÉS de `tenant.scope` (ya fijó la organización).
 */
final class EnsureFeature
{
    public function __construct(private readonly TenantFeatures $features) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $this->features->assertHas($feature);

        return $next($request);
    }
}
