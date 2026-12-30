<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Identity\Http\Middleware\SetCurrentOrganization;
use Illuminate\Routing\Middleware\SubstituteBindings;

/**
 * Regresión del hallazgo CRÍTICO de la auditoría 2026-12-29.
 *
 * El route-model binding de {user}/{role} corría ANTES de fijar la organización
 * del usuario autenticado, así que ResolveTenantFromHost (que fija la organización
 * a partir del Host) dejaba resolver —y los controladores de Identity usan el
 * modelo ligado SIN re-validar la organización— usuarios y roles de OTRA
 * organización manipulando la cabecera Host. El arreglo (bootstrap/app.php) mueve
 * SetCurrentOrganization delante de SubstituteBindings en la lista de prioridad.
 *
 * Esta garantía se verifica a nivel estructural (orden de middleware) porque una
 * prueba HTTP no es fiable aquí: en el harness de pruebas la organización de cada
 * modelo creado depende de la organización ambiental (singleton scoped), que el
 * propio montaje contamina; en producción cada petición es un proceso limpio y el
 * orden de middleware es lo que garantiza el aislamiento.
 */
final class TenantBindingIsolationTest extends IdentityTestCase
{
    public function test_set_current_organization_runs_before_route_model_binding(): void
    {
        $router = app('router');

        // Varias rutas con binding implícito de modelos de negocio deben cumplirlo.
        $uris = ['api/v1/admin/users/{user}', 'api/v1/admin/roles/{role}'];

        foreach ($uris as $uri) {
            $route = collect($router->getRoutes()->getRoutes())
                ->first(fn ($r) => $r->uri() === $uri);
            $this->assertNotNull($route, "No se encontró la ruta {$uri}.");

            $mw = array_values(array_filter($router->gatherRouteMiddleware($route), 'is_string'));
            $posOrg = array_search(SetCurrentOrganization::class, $mw, true);
            $posBind = array_search(SubstituteBindings::class, $mw, true);

            $this->assertNotFalse($posOrg, "SetCurrentOrganization no está en la cadena de {$uri}.");
            $this->assertNotFalse($posBind, "SubstituteBindings no está en la cadena de {$uri}.");
            $this->assertLessThan(
                $posBind,
                $posOrg,
                "En {$uri}, SetCurrentOrganization DEBE ejecutarse antes que SubstituteBindings; si no, el route-model binding usa la organización del Host y permite cruzar organizaciones.",
            );
        }
    }
}
