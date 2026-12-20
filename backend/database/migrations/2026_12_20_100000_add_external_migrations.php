<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migración desde otros sistemas de hosting (AUT, docs/00 §28; máquina de estados 35).
 * Reproduce database/schema.sql: tablas external_migrations y external_migration_items.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE external_migrations (
                id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id       uuid NOT NULL REFERENCES organizations(id),
                tenant_account_id     uuid NULL REFERENCES tenant_accounts(id),
                source_system         text NOT NULL CHECK (source_system IN ('whmcs','blesta','boxbilling','hostbill','clientexec','whm','custom_api','csv')),
                source_kind           text NOT NULL CHECK (source_kind IN ('database_dump','api','csv_bundle')),
                source_version        text NULL,
                file_id               uuid NULL REFERENCES files(id),
                credentials_secret_id uuid NULL REFERENCES secrets(id),
                entities              jsonb NOT NULL DEFAULT '[]',
                mapping               jsonb NOT NULL DEFAULT '{}',
                counts                jsonb NOT NULL DEFAULT '{}',
                status                text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','analyzing','mapped','dry_run_ready','importing','completed','failed','cancelled')),
                report_file_id        uuid NULL REFERENCES files(id),
                error_message         text NULL,
                started_at            timestamptz NULL,
                finished_at           timestamptz NULL,
                version               integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (source_kind <> 'api' OR credentials_secret_id IS NOT NULL),
                CHECK (source_kind = 'api' OR file_id IS NOT NULL)
            )
        SQL);
        DB::statement('CREATE INDEX external_migrations_org_status_created_idx ON external_migrations (organization_id, status, created_at DESC)');
        DB::statement("COMMENT ON TABLE external_migrations IS 'Migración desde WHMCS, Blesta, BoxBilling, HostBill, Clientexec, una API a medida o CSV: análisis, mapeo, simulación, importación reanudable y reporte (máquina 35).'");

        DB::statement(<<<'SQL'
            CREATE TABLE external_migration_items (
                id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id       uuid NOT NULL REFERENCES organizations(id),
                external_migration_id uuid NOT NULL REFERENCES external_migrations(id) ON DELETE CASCADE,
                entity                text NOT NULL CHECK (entity IN ('customers','contacts','products','services','domains','invoices','payments','tickets')),
                external_id           text NOT NULL,
                target_table          text NULL,
                target_id             uuid NULL,
                status                text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','imported','skipped','error')),
                error_message         text NULL,
                payload_sha256        char(64) NULL,
                version               integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                UNIQUE (external_migration_id, entity, external_id)
            )
        SQL);
        DB::statement('CREATE INDEX external_migration_items_org_mig_status_idx ON external_migration_items (organization_id, external_migration_id, status)');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS external_migration_items');
        DB::statement('DROP TABLE IF EXISTS external_migrations');
    }
};
