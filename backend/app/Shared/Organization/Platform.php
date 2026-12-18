<?php

declare(strict_types=1);

namespace App\Shared\Organization;

use Illuminate\Support\Facades\DB;

/**
 * Salida explícita y auditable para los caminos que CRUZAN organizaciones a propósito
 * (T-45 / W10, Opción A del plan de RLS): el login resuelve el usuario por correo entre
 * todas las organizaciones ANTES de autenticar, la web comercial resuelve el inquilino por
 * host, y la consola del operador lista y gestiona a todos los inquilinos. Esos caminos ya
 * usan `withoutGlobalScope('organization')` en Eloquent; bajo seguridad de filas (RLS)
 * quedarían bloqueados salvo que además desactiven la política para esta conexión.
 *
 * `crossOrg()` desactiva la política (GUC `app.rls_bypass`) solo durante el callback y la
 * restaura al valor previo al terminar (incluso ante excepción), así que anida sin fugar el
 * bypass al resto de la petición. Va SIEMPRE junto al `withoutGlobalScope('organization')`,
 * para que el cruce de organización quede en un solo lugar explícito.
 *
 * Hoy ninguna política lee esta GUC (RLS se habilita por fases): es inerte hasta entonces.
 */
final class Platform
{
    /**
     * @template T
     *
     * @param  callable():T  $cb
     * @return T
     */
    public static function crossOrg(callable $cb): mixed
    {
        $previous = DB::selectOne("SELECT current_setting('app.rls_bypass', true) AS v")->v ?? null;
        DB::statement("SET app.rls_bypass = 'on'");
        try {
            return $cb();
        } finally {
            if ($previous === null || $previous === '') {
                DB::statement('RESET app.rls_bypass');
            } else {
                DB::statement("SET app.rls_bypass = '".str_replace("'", '', $previous)."'");
            }
        }
    }
}
