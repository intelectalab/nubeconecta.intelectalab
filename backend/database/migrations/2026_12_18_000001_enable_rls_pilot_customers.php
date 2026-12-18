<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seguridad de filas (RLS) de PostgreSQL — PILOTO sobre `customers` (T-45, Fase 1).
 *
 * Segunda capa de aislamiento por organización bajo la capa de aplicación (el scope
 * global BelongsToOrganization). Aunque una consulta se salte el scope, PostgreSQL no
 * devuelve filas de otra organización cuando corre como un rol SIN bypassrls (en
 * producción `hub_app`; las migraciones y la consola corren como `hub_owner`,
 * superusuario, que sigue sin verse afectado).
 *
 * La política lee dos GUC por conexión que fija `CurrentOrganization::set()` y el helper
 * `Platform::crossOrg()` (ya presentes, Fase 0): `app.current_organization` (uuid actual)
 * y `app.rls_bypass` (escape explícito para los cruces legítimos de organización).
 * `current_setting(..., true)` devuelve NULL si no está fijada → la comparación es falsa
 * → no ve nada (seguro por defecto). Idempotente. Solo PostgreSQL. Reversible por `down`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE customers ENABLE ROW LEVEL SECURITY;
            ALTER TABLE customers FORCE ROW LEVEL SECURITY;
            DROP POLICY IF EXISTS org_isolation ON customers;
            CREATE POLICY org_isolation ON customers
              USING (
                current_setting('app.rls_bypass', true) = 'on'
                OR organization_id = current_setting('app.current_organization', true)::uuid
              )
              WITH CHECK (
                current_setting('app.rls_bypass', true) = 'on'
                OR organization_id = current_setting('app.current_organization', true)::uuid
              );
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DROP POLICY IF EXISTS org_isolation ON customers;
            ALTER TABLE customers NO FORCE ROW LEVEL SECURITY;
            ALTER TABLE customers DISABLE ROW LEVEL SECURITY;
        SQL);
    }
};
