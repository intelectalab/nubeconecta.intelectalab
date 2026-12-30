<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Middleware\EnsureActiveSession;
use App\Modules\Identity\Http\Middleware\EnsureUserType;
use App\Modules\Identity\Http\Middleware\ResolveTenantFromHost;
use App\Modules\Identity\Http\Middleware\ApplyTenantImpersonation;
use App\Modules\Identity\Http\Middleware\SetCurrentOrganization;
use App\Modules\Tenancy\Http\Middleware\AuthenticateSaasService;
use App\Modules\Tenancy\Http\Middleware\EnsureOperator;
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Middleware\Idempotency;
use App\Shared\Http\Middleware\RequirePermission;
use App\Shared\Http\Middleware\RequireRecentMfa;
use App\Shared\Http\Middleware\SetLocaleFromHeader;
use App\Shared\Http\Problem\ProblemRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // La app corre tras el nginx del host (gateway Docker 172.16/12). Confiamos en
        // el proxy SOLO para -For (IP real del cliente: auditoría y rate-limit por IP) y
        // -Proto (esquema https). NO confiamos en -Host ni -Port: el host nginx reenvía
        // X-Forwarded-Host VACÍO y Symfony Request::getPort() hacía $host[0] sobre ''
        // ("Uninitialized string offset 0") → 500 en cada request (incidente 2026-11-11).
        $middleware->trustProxies(
            at: ['172.16.0.0/12', '127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Los sitios de las empresas usan direcciones que también existen en la web comercial (/dominios,
        // /libro-de-reclamaciones…): se resuelven por dominio antes de buscar la ruta.
        $middleware->append(App\Modules\WebConnector\Http\Middleware\ServeTenantSite::class);

        // Sanctum: las SPA (admin y portal) se autentican con cookie de sesión
        // cuando su origen está en SANCTUM_STATEFUL_DOMAINS (docs/00 §2).
        $middleware->statefulApi();
        // El cliente abre su enlace de un solo uso sin sesión (el token de la URL es la credencial). Si el
        // enlace está en el dominio del panel, Sanctum lo trataría como SPA y exigiría CSRF (419).
        $middleware->validateCsrfTokens(except: ['api/v1/public/vault/one-time/*']);
        // W6: además de SANCTUM_STATEFUL_DOMAINS, los dominios propios ACTIVOS de los
        // inquilinos también son stateful (conjunto cacheado desde la BD, cerrado por defecto).
        $middleware->replaceInGroup('api', \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class, \App\Modules\Tenancy\Http\Middleware\EnsureFrontendRequestsAreStatefulForTenants::class);

        $middleware->api(prepend: [AssignRequestId::class, SetLocaleFromHeader::class, ResolveTenantFromHost::class, App\Modules\WebConnector\Http\Middleware\AuthenticateWpSite::class]);

        // Contratos para los módulos (backend/README.md, "Contratos compartidos").
        $middleware->alias([
            'permission' => RequirePermission::class,
            'mfa.recent' => RequireRecentMfa::class,
            'idempotency' => Idempotency::class,
            'session.active' => EnsureActiveSession::class,
            'user.type' => EnsureUserType::class,
            'tenant.scope' => SetCurrentOrganization::class,
            'tenant.impersonate' => ApplyTenantImpersonation::class,
            'operator' => EnsureOperator::class,
            'feature' => App\Shared\Http\Middleware\EnsureFeature::class,
            'tenant.not_suspended' => App\Shared\Http\Middleware\EnsureTenantNotSuspended::class,
            'saas.service_token' => AuthenticateSaasService::class,
            'api.token.guard' => App\Modules\Identity\Http\Middleware\EnforceApiTokenAbilities::class,
        ]);
        // tenant.scope va entre auth:sanctum y session.active: fija la organización
        // del usuario autenticado para que el filtro global aísle sus datos antes de
        // que session.active consulte user_sessions (scopeado). Multitenancy Fase 1.
        // tenant.not_suspended (W2): tras fijar la organización, responde 423 a las
        // escrituras del personal de un inquilino suspendido/cancelado (RN-TEN-009).
        // tenant.impersonate (solo lectura) va al final: tras validar la sesión del
        // operador en SU organización, el superadmin puede ver un inquilino; fija la
        // organización del inquilino y bloquea escrituras durante esa vista.
        // api.token.guard va al final: tras resolver al usuario y su token, limita a los
        // tokens de API a la lista blanca de la API pública (seguro por defecto).
        $middleware->group('hub.auth', ['auth:sanctum', 'tenant.scope', 'session.active', 'tenant.not_suspended', 'tenant.impersonate', 'api.token.guard']);

        // SEGURIDAD (aislamiento entre inquilinos): la organización del usuario
        // autenticado debe fijarse ANTES de SubstituteBindings. La prioridad por
        // defecto de Laravel coloca auth:sanctum y SubstituteBindings antes que
        // tenant.scope, así que el route-model binding de {user}/{role} resolvía el
        // objeto bajo la organización del Host (ResolveTenantFromHost), permitiendo
        // a un admin leer/editar usuarios y roles de OTRA organización. Al insertar
        // SetCurrentOrganization en la lista de prioridad justo antes de
        // SubstituteBindings, el binding ya ocurre con la organización del usuario.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: SetCurrentOrganization::class,
        );

        // La API nunca redirige a una pantalla de login: responde 401 problem+json.
        $middleware->redirectGuestsTo(fn (Request $request) => ProblemRenderer::shouldRender($request) ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errores RFC 9457 (application/problem+json) en toda la API (docs/06 §5).
        $exceptions->render(fn (Throwable $e, Request $request) => app(ProblemRenderer::class)->render($e, $request));
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => ProblemRenderer::shouldRender($request));
    })->create();
