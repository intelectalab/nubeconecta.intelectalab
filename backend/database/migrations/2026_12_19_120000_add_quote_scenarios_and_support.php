<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §30 (Tramo 3): escenarios de una propuesta de proyecto (`quote_scenarios`; informan al
 * cliente, no suman al total) y soporte por propuesta en `quote_versions` (RN-WRK-004).
 * Idempotente. Solo PostgreSQL. El canónico database/schema.sql lo refleja.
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
            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS support_days_per_phase integer NULL CHECK (support_days_per_phase >= 0);
            ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS golive_support_months integer NULL CHECK (golive_support_months >= 0);

            CREATE TABLE IF NOT EXISTS quote_scenarios (
                id                          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id             uuid NOT NULL REFERENCES organizations(id),
                quote_version_id            uuid NOT NULL REFERENCES quote_versions(id) ON DELETE CASCADE,
                name                        text NOT NULL,
                mechanism                   text NULL,
                service_amount_minor        bigint NOT NULL DEFAULT 0 CHECK (service_amount_minor >= 0),
                currency                    char(3) NOT NULL CHECK (currency IN ('PEN','USD')),
                provider_estimate_min_minor bigint NULL CHECK (provider_estimate_min_minor >= 0),
                provider_estimate_max_minor bigint NULL CHECK (provider_estimate_max_minor >= 0),
                provider_currency           char(3) NULL CHECK (provider_currency ~ '^[A-Z]{3}$'),
                provider_period             text NULL CHECK (provider_period IN ('monthly','one_time')),
                note                        text NULL,
                is_recommended              boolean NOT NULL DEFAULT false,
                sort_order                  integer NOT NULL DEFAULT 0,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (provider_estimate_min_minor IS NULL OR provider_estimate_max_minor IS NULL OR provider_estimate_min_minor <= provider_estimate_max_minor)
            );
            CREATE INDEX IF NOT EXISTS quote_scenarios_organization_id_quote_version_id_idx ON quote_scenarios (organization_id, quote_version_id);
            CREATE UNIQUE INDEX IF NOT EXISTS quote_scenarios_one_recommended_idx ON quote_scenarios (quote_version_id) WHERE is_recommended;
            SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a las tablas nuevas.
        // En un schema.sql fresco lo cubre el GRANT ON ALL TABLES; en BD incrementales, aquí.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON quote_scenarios TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DROP TABLE IF EXISTS quote_scenarios;
            ALTER TABLE quote_versions DROP COLUMN IF EXISTS support_days_per_phase;
            ALTER TABLE quote_versions DROP COLUMN IF EXISTS golive_support_months;
            SQL);
    }
};
