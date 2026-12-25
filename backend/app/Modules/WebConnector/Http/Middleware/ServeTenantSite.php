<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Middleware;

use App\Modules\WebConnector\Http\Controllers\SiteRenderController;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sirve el sitio publicado de una empresa en su dominio. El panel, el portal y la API siguen en las mismas rutas de siempre. */
final class ServeTenantSite
{
    private const SYSTEM = '#^/(api|admin|portal|embed|build|storage|img|sitio|internal|sanctum|horizon|up|\.well-known)(/|$)|\.(js|css|map|ico|png|jpe?g|svg|webp|woff2?)$#i';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('hub.tenancy.serve_tenant_sites') || ! $request->isMethodSafe() || preg_match(self::SYSTEM, $request->getPathInfo()) === 1) {
            return $next($request);
        }

        return app(SiteRenderController::class)->renderForHost($request->getHost(), trim($request->getPathInfo(), '/')) ?? $next($request);
    }
}
