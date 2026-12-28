<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Almacenamiento de objetos (historia 526, §29, RN-INV-016/017):
 * - storage_plan_specs (CAT): ficha de un plan de almacenamiento para reventa
 *   (cuota, objetos, política de egreso, inmutabilidad, proveedor).
 * - object_storage_buckets (INV): detalle de un bucket (cuota, uso, inmutabilidad,
 *   egreso), que extiende resources(type='storage') como servers/hosting_nodes.
 *
 * Reproduce database/schema.sql. Idempotente (IF NOT EXISTS).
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
            CREATE TABLE IF NOT EXISTS storage_plan_specs (
                id                 uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id    uuid NOT NULL REFERENCES organizations(id),
                product_id         uuid NOT NULL UNIQUE REFERENCES products(id),
                quota_gb           integer NOT NULL CHECK (quota_gb > 0),
                max_objects        bigint NULL CHECK (max_objects > 0),
                egress_policy      text NOT NULL DEFAULT 'metered' CHECK (egress_policy IN ('free','free_to_partners','free_up_to_storage','metered')),
                egress_included_gb integer NULL CHECK (egress_included_gb >= 0),
                immutable_days     integer NULL CHECK (immutable_days >= 0),
                min_storage_days   integer NULL CHECK (min_storage_days >= 0),
                region             text NULL,
                provider_id        uuid NOT NULL REFERENCES providers(id),
                provider_plan_ref  text NULL,
                version            integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE INDEX IF NOT EXISTS storage_plan_specs_org_provider_idx ON storage_plan_specs (organization_id, provider_id);

            CREATE TABLE IF NOT EXISTS object_storage_buckets (
                id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id uuid NOT NULL REFERENCES organizations(id),
                resource_id     uuid NOT NULL UNIQUE REFERENCES resources(id),
                bucket_name     text NOT NULL,
                region          text NULL,
                quota_bytes     bigint NULL CHECK (quota_bytes >= 0),
                used_bytes      bigint NOT NULL DEFAULT 0 CHECK (used_bytes >= 0),
                object_count    bigint NOT NULL DEFAULT 0 CHECK (object_count >= 0),
                immutable_days  integer NULL CHECK (immutable_days >= 0),
                egress_policy   text NULL CHECK (egress_policy IN ('free','free_to_partners','free_up_to_storage','metered')),
                usage_synced_at timestamptz NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (bucket_name <> '')
            );
            CREATE INDEX IF NOT EXISTS object_storage_buckets_org_name_idx ON object_storage_buckets (organization_id, bucket_name);
        SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a las tablas nuevas.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON storage_plan_specs, object_storage_buckets TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('DROP TABLE IF EXISTS object_storage_buckets; DROP TABLE IF EXISTS storage_plan_specs;');
    }
};
