<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §30 / RN-SAL-012 (Tramo 1): propuestas de proyecto a medida. `quotes.kind`,
 * cabecera del proyecto en `quote_versions`, y las tablas `quote_phases` (fases) y
 * `quote_phase_items` (alcance). Idempotente. Solo PostgreSQL. El canónico
 * database/schema.sql lo refleja.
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
            ALTER TABLE quotes ADD COLUMN IF NOT EXISTS kind text NOT NULL DEFAULT 'standard';
            ALTER TABLE quotes DROP CONSTRAINT IF EXISTS quotes_kind_check;
            ALTER TABLE quotes ADD CONSTRAINT quotes_kind_check CHECK (kind IN ('standard','project'));

            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS project_name text NULL;
            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS service_label text NULL;
            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS modality text NULL;
            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS issued_on date NULL;
            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS revised_on date NULL;

            CREATE TABLE IF NOT EXISTS quote_phases (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                quote_version_id uuid NOT NULL REFERENCES quote_versions(id) ON DELETE CASCADE,
                code             integer NOT NULL DEFAULT 1 CHECK (code >= 1),
                name             text NOT NULL,
                summary          text NULL,
                min_weeks        integer NULL CHECK (min_weeks >= 0),
                max_weeks        integer NULL CHECK (max_weeks >= 0),
                hours            numeric(8,2) NULL CHECK (hours >= 0),
                amount_minor     bigint NOT NULL DEFAULT 0 CHECK (amount_minor >= 0),
                currency         char(3) NOT NULL CHECK (currency IN ('PEN','USD')),
                activation       text NOT NULL DEFAULT 'always' CHECK (activation IN ('always','on_trigger','optional')),
                trigger_description text NULL,
                sort_order       integer NOT NULL DEFAULT 0,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (min_weeks IS NULL OR max_weeks IS NULL OR max_weeks >= min_weeks),
                CHECK (activation <> 'on_trigger' OR (trigger_description IS NOT NULL AND length(btrim(trigger_description)) > 0))
            );
            CREATE INDEX IF NOT EXISTS quote_phases_organization_id_quote_version_id_idx ON quote_phases (organization_id, quote_version_id);

            CREATE TABLE IF NOT EXISTS quote_phase_items (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                quote_phase_id   uuid NOT NULL REFERENCES quote_phases(id) ON DELETE CASCADE,
                component        text NOT NULL,
                activities       text NOT NULL,
                hours            numeric(8,2) NULL CHECK (hours >= 0),
                sort_order       integer NOT NULL DEFAULT 0,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE INDEX IF NOT EXISTS quote_phase_items_organization_id_quote_phase_id_idx ON quote_phase_items (organization_id, quote_phase_id);
        SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a las tablas nuevas.
        // En un schema.sql fresco lo cubre el GRANT ON ALL TABLES; en BD incrementales, aquí.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON quote_phases, quote_phase_items TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DROP TABLE IF EXISTS quote_phase_items;
            DROP TABLE IF EXISTS quote_phases;
            ALTER TABLE quote_versions DROP COLUMN IF EXISTS revised_on, DROP COLUMN IF EXISTS issued_on,
                DROP COLUMN IF EXISTS modality, DROP COLUMN IF EXISTS service_label, DROP COLUMN IF EXISTS project_name;
            ALTER TABLE quotes DROP CONSTRAINT IF EXISTS quotes_kind_check;
            ALTER TABLE quotes DROP COLUMN IF EXISTS kind;
        SQL);
    }
};
