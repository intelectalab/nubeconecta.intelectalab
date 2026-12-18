<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seguridad de filas (RLS) de PostgreSQL en TODAS las tablas de negocio (T-45, Fase 2).
 *
 * Generaliza el piloto de `customers`: recorre todas las tablas de `public` que tienen
 * columna `organization_id` y les aplica ENABLE+FORCE ROW LEVEL SECURITY + la política
 * `org_isolation` (misma forma que el piloto). Idempotente (DROP POLICY IF EXISTS), solo
 * PostgreSQL, reversible por `down`.
 *
 * La política lee las GUC por conexión que fija `CurrentOrganization::set()` y el helper
 * `Platform::crossOrg()` (Fase 0): `app.current_organization` y `app.rls_bypass`.
 * `current_setting(..., true)` → NULL si no está fijada → no ve nada (seguro por defecto).
 *
 * Nota: aplica también a `customers`, que el piloto ya habilitó; el DROP POLICY IF EXISTS
 * lo hace idempotente. Los roles con bypassrls (hub_owner, migraciones/consola) no se ven
 * afectados; en runtime la app corre como hub_app (sin bypass).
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
            DO $$
            DECLARE t text;
            BEGIN
                FOR t IN
                    SELECT c.table_name
                    FROM information_schema.columns c
                    JOIN information_schema.tables tb
                      ON tb.table_schema = c.table_schema AND tb.table_name = c.table_name
                    WHERE c.table_schema = 'public'
                      AND c.column_name = 'organization_id'
                      AND tb.table_type = 'BASE TABLE'
                LOOP
                    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
                    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
                    EXECUTE format('DROP POLICY IF EXISTS org_isolation ON %I', t);
                    EXECUTE format(
                        'CREATE POLICY org_isolation ON %I '
                        || 'USING ('
                        || '  current_setting(''app.rls_bypass'', true) = ''on'' '
                        || '  OR organization_id = current_setting(''app.current_organization'', true)::uuid'
                        || ') '
                        || 'WITH CHECK ('
                        || '  current_setting(''app.rls_bypass'', true) = ''on'' '
                        || '  OR organization_id = current_setting(''app.current_organization'', true)::uuid'
                        || ')',
                        t
                    );
                END LOOP;
            END $$;
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DO $$
            DECLARE t text;
            BEGIN
                FOR t IN
                    SELECT c.table_name
                    FROM information_schema.columns c
                    JOIN information_schema.tables tb
                      ON tb.table_schema = c.table_schema AND tb.table_name = c.table_name
                    WHERE c.table_schema = 'public'
                      AND c.column_name = 'organization_id'
                      AND tb.table_type = 'BASE TABLE'
                LOOP
                    EXECUTE format('DROP POLICY IF EXISTS org_isolation ON %I', t);
                    EXECUTE format('ALTER TABLE %I NO FORCE ROW LEVEL SECURITY', t);
                    EXECUTE format('ALTER TABLE %I DISABLE ROW LEVEL SECURITY', t);
                END LOOP;
            END $$;
        SQL);
    }
};
