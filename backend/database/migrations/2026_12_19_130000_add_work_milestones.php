<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §30 (Tramo 5, RN-SAL-014): aceptar una propuesta de proyecto crea un proyecto de trabajo con un
 * hito por fase. `quotes.accepted_scenario_id`, `work_projects.quote_id` / `golive_support_until`
 * y la tabla `work_milestones`. Idempotente. Solo PostgreSQL. El canónico database/schema.sql lo refleja.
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
            ALTER TABLE quotes ADD COLUMN IF NOT EXISTS accepted_scenario_id uuid NULL REFERENCES quote_scenarios(id);

            ALTER TABLE work_projects ADD COLUMN IF NOT EXISTS quote_id uuid NULL REFERENCES quotes(id);
            ALTER TABLE work_projects ADD COLUMN IF NOT EXISTS golive_support_until date NULL;
            CREATE UNIQUE INDEX IF NOT EXISTS work_projects_quote_uq ON work_projects (quote_id) WHERE quote_id IS NOT NULL;

            CREATE TABLE IF NOT EXISTS work_milestones (
                id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id    uuid NOT NULL REFERENCES organizations(id),
                work_project_id    uuid NOT NULL REFERENCES work_projects(id) ON DELETE CASCADE,
                quote_phase_id     uuid NULL REFERENCES quote_phases(id),
                name               text NOT NULL,
                sort_order         integer NOT NULL DEFAULT 0,
                activation         text NOT NULL DEFAULT 'always' CHECK (activation IN ('always','on_trigger','optional')),
                status             text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','active','delivered','accepted','skipped')),
                hours_budget       numeric(8,2) NULL CHECK (hours_budget >= 0),
                amount_minor       bigint NOT NULL DEFAULT 0 CHECK (amount_minor >= 0),
                currency           char(3) NULL CHECK (currency IN ('PEN','USD')),
                activated_at       timestamptz NULL,
                activation_reason  text NULL,
                delivered_at       timestamptz NULL,
                accepted_at        timestamptz NULL,
                acceptance_file_id uuid NULL REFERENCES files(id),
                invoice_id         uuid NULL REFERENCES invoices(id),
                support_until      date NULL,
                skipped_reason     text NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (status NOT IN ('active','delivered','accepted') OR activation = 'always' OR (activation_reason IS NOT NULL AND length(btrim(activation_reason)) > 0)),
                CHECK (status <> 'accepted' OR acceptance_file_id IS NOT NULL),
                CHECK (status <> 'skipped' OR (skipped_reason IS NOT NULL AND length(btrim(skipped_reason)) > 0))
            );
            CREATE INDEX IF NOT EXISTS work_milestones_project_idx ON work_milestones (organization_id, work_project_id, sort_order);
            CREATE UNIQUE INDEX IF NOT EXISTS work_milestones_phase_uq ON work_milestones (work_project_id, quote_phase_id) WHERE quote_phase_id IS NOT NULL;
            CREATE UNIQUE INDEX IF NOT EXISTS work_milestones_invoice_uq ON work_milestones (invoice_id) WHERE invoice_id IS NOT NULL;
            SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a la tabla nueva.
        // En un schema.sql fresco lo cubre el GRANT ON ALL TABLES; en BD incrementales, aquí.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON work_milestones TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DROP TABLE IF EXISTS work_milestones;
            DROP INDEX IF EXISTS work_projects_quote_uq;
            ALTER TABLE work_projects DROP COLUMN IF EXISTS quote_id;
            ALTER TABLE work_projects DROP COLUMN IF EXISTS golive_support_until;
            ALTER TABLE quotes DROP COLUMN IF EXISTS accepted_scenario_id;
            SQL);
    }
};
