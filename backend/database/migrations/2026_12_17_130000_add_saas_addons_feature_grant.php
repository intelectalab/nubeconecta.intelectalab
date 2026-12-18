<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * W3 / RN-TEN-022: un complemento `saas_addons.kind = 'feature'` concede a un
 * inquilino una función (`feature_code`) que su plan no incluye. Alinea el esquema
 * con docs/01 (§522-523): `kind` suma 'feature' y nueva columna `feature_code`
 * (uno de los códigos de `saas_plans.features`, obligatorio solo cuando kind='feature').
 * Idempotente. Solo PostgreSQL. El canónico database/schema.sql lo refleja.
 */
return new class extends Migration
{
    private const FEATURE_CODES = "'wordpress_connector','site_templates','ai_assistant','service_map','vault','api_access','outbound_webhooks','kpi_dashboard','priority_support','custom_portal_domain','custom_projects'";

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $codes = self::FEATURE_CODES;
        $db->unprepared(<<<SQL
            ALTER TABLE saas_addons DROP CONSTRAINT IF EXISTS saas_addons_kind_check;
            ALTER TABLE saas_addons ADD CONSTRAINT saas_addons_kind_check
                CHECK (kind IN ('extra_customers_block','extra_brand','extra_staff_user','assisted_migration','feature','other'));

            ALTER TABLE saas_addons ADD COLUMN IF NOT EXISTS feature_code text NULL;

            ALTER TABLE saas_addons DROP CONSTRAINT IF EXISTS saas_addons_feature_code_values_check;
            ALTER TABLE saas_addons ADD CONSTRAINT saas_addons_feature_code_values_check
                CHECK (feature_code IS NULL OR feature_code IN ($codes));

            ALTER TABLE saas_addons DROP CONSTRAINT IF EXISTS saas_addons_feature_code_required_check;
            ALTER TABLE saas_addons ADD CONSTRAINT saas_addons_feature_code_required_check
                CHECK (kind <> 'feature' OR feature_code IS NOT NULL);
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE saas_addons DROP CONSTRAINT IF EXISTS saas_addons_feature_code_required_check;
            ALTER TABLE saas_addons DROP CONSTRAINT IF EXISTS saas_addons_feature_code_values_check;
            ALTER TABLE saas_addons DROP COLUMN IF EXISTS feature_code;
            ALTER TABLE saas_addons DROP CONSTRAINT IF EXISTS saas_addons_kind_check;
            ALTER TABLE saas_addons ADD CONSTRAINT saas_addons_kind_check
                CHECK (kind IN ('extra_customers_block','extra_brand','extra_staff_user','assisted_migration','other'));
        SQL);
    }
};
