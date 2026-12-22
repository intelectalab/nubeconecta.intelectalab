<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seguridad de filas (RLS) — re-aplicación a las tablas de negocio creadas DESPUÉS de la
 * Fase 2 (T-45, regla 2 de CLAUDE.md).
 *
 * La Fase 2 (`2026_12_18_000002_enable_rls_all_org_tables`) habilitó RLS en todas las
 * tablas con `organization_id` que existían ese día. Tablas de negocio posteriores
 * (p. ej. §30 `project_quotes`/`proposal_clauses`/`quote_scenarios`/`work_milestones`,
 * `external_migrations`, `site_code_blocks`) quedaron fuera porque aún no existían.
 *
 * Esta migración vuelve a recorrer TODAS las tablas de `public` con columna
 * `organization_id` y les aplica ENABLE+FORCE ROW LEVEL SECURITY + la política
 * `org_isolation` (idéntica a la Fase 2). Es idempotente (DROP POLICY IF EXISTS), así que
 * re-aplicarla a las tablas que la Fase 2 ya cubría no cambia nada; solo suma las nuevas.
 *
 * `down` es intencionalmente un no-op: revertir esta migración NO debe quitar RLS de las
 * tablas que la Fase 2 sigue administrando. Para deshabilitar RLS por completo se revierte
 * la Fase 2. Solo PostgreSQL; roles con bypassrls (hub_owner, migraciones, consola) no se
 * ven afectados; en runtime la app corre como hub_app (sin bypass).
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
        // No-op a propósito: ver el comentario de cabecera. La Fase 2 sigue siendo la
        // dueña del ciclo de vida de RLS; esta migración solo rellena las tablas nuevas.
    }
};
