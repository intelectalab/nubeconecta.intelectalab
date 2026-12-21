<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §30 / RN-SAL-015 (Tramo 2): biblioteca de condiciones (`proposal_clauses`) y condiciones
 * copiadas a cada versión de propuesta (`quote_clauses`). Idempotente. Solo PostgreSQL.
 * El canónico database/schema.sql lo refleja.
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
            CREATE TABLE IF NOT EXISTS proposal_clauses (
                id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id uuid NOT NULL REFERENCES organizations(id),
                kind            text NOT NULL CHECK (kind IN ('includes','excludes','assumption','clarification','condition')),
                title           text NULL,
                body            text NOT NULL,
                tags            text[] NOT NULL DEFAULT '{}',
                is_active       boolean NOT NULL DEFAULT true,
                sort_order      integer NOT NULL DEFAULT 0,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE INDEX IF NOT EXISTS proposal_clauses_organization_id_kind_idx ON proposal_clauses (organization_id, kind);

            CREATE TABLE IF NOT EXISTS quote_clauses (
                id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id    uuid NOT NULL REFERENCES organizations(id),
                quote_version_id   uuid NOT NULL REFERENCES quote_versions(id) ON DELETE CASCADE,
                proposal_clause_id uuid NULL REFERENCES proposal_clauses(id) ON DELETE SET NULL,   -- solo rastro del origen; es una copia, no una referencia viva
                kind               text NOT NULL CHECK (kind IN ('includes','excludes','assumption','clarification','condition')),
                body               text NOT NULL,
                sort_order         integer NOT NULL DEFAULT 0,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE INDEX IF NOT EXISTS quote_clauses_organization_id_quote_version_id_idx ON quote_clauses (organization_id, quote_version_id);
            SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a las tablas nuevas.
        // En un schema.sql fresco lo cubre el GRANT ON ALL TABLES; en BD incrementales, aquí.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON proposal_clauses, quote_clauses TO hub_app;');
        }
                }

                public function down(): void
                {
                    $db = DB::connection($this->getConnection());
                    if ($db->getDriverName() !== 'pgsql') {
                        return;
                    }

                    $db->unprepared(<<<'SQL'
                        DROP TABLE IF EXISTS quote_clauses;
                        DROP TABLE IF EXISTS proposal_clauses;
        SQL);
    }
};
