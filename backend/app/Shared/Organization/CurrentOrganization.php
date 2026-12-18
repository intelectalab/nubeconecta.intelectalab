<?php

declare(strict_types=1);

namespace App\Shared\Organization;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Organización operadora de la petición (docs/00 §19: hoy una sola fila).
 * Orden: valor fijado explícitamente (jobs, comandos, pruebas) → HUB_ORGANIZATION_ID
 * → la primera fila de `organizations`. Registrada como scoped: se reinicia en
 * cada petición o job.
 */
final class CurrentOrganization
{
    private ?string $id = null;

    public function set(?string $organizationId): void
    {
        $this->id = $organizationId;
        $this->syncGuc($organizationId);
    }

    /**
     * Ejecuta $cb con la organización fijada temporalmente y la restaura después
     * (incluso ante excepción). Útil para evaluar reglas propias de la organización
     * de un usuario sin alterar el scope de la petición (p. ej. mientras se ve a un
     * inquilino en modo solo lectura, los gates de 2FA/contraseña del superadmin se
     * evalúan contra SU organización, no la del inquilino).
     *
     * @template T
     * @param  callable():T  $cb
     * @return T
     */
    public function runAs(?string $organizationId, callable $cb): mixed
    {
        $previous = $this->id;
        $this->id = $organizationId;
        $this->syncGuc($organizationId);
        try {
            return $cb();
        } finally {
            $this->id = $previous;
            $this->syncGuc($previous);
        }
    }

    public function id(): string
    {
        return $this->idOrNull()
            ?? throw new RuntimeException('No hay organización operadora. Ejecute el seeder o php artisan hub:create-superadmin.');
    }

    public function idOrNull(): ?string
    {
        if ($this->id === null) {
            $resolved = $this->resolve();
            if ($resolved !== null) {
                $this->id = $resolved;
                $this->syncGuc($resolved);
            }
        }

        return $this->id;
    }

    private function resolve(): ?string
    {
        $configured = config('hub.organization.id');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $id = DB::table('organizations')->whereNull('deleted_at')->orderBy('created_at')->orderBy('id')->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     * Mantiene sincronizada la GUC de PostgreSQL `app.current_organization` con la
     * organización activa de la aplicación, para que la seguridad de filas (RLS, T-45,
     * W10) filtre por la MISMA organización que el scope de Eloquent `BelongsToOrganization`.
     * Como web, jobs, comandos y pruebas pasan todos por este objeto (set/runAs/resolución
     * perezosa), la GUC queda fijada sin tocar cada caso. Si todavía no hay conexión a la
     * base (arranque muy temprano), no pasa nada: el scope de aplicación sigue aislando y
     * la GUC se fija en la primera consulta que establezca la organización.
     *
     * Hoy NINGUNA política lee esta GUC (se habilitan por fases): este hook es inerte
     * hasta que se active RLS. El $id es un UUID validado; se quitan comillas por si acaso.
     */
    private function syncGuc(?string $id): void
    {
        try {
            if ($id === null) {
                DB::statement('RESET app.current_organization');
            } else {
                DB::statement("SET app.current_organization = '".str_replace("'", '', $id)."'");
            }
        } catch (\Throwable) {
            // Defensa en profundidad: nunca romper la petición por no poder fijar la GUC.
        }
    }
}
