<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Soporte de NubeConecta al proveedor (RN-TEN-017, historia 517): un ticket que
 * abre el personal de un inquilino vive en la organización operadora y se enlaza
 * a su cuenta con tickets.tenant_account_id. La guarda RN-TEN-017 exige que un
 * ticket con tenant_account_id tenga siempre customer_id (el operator_customer_id
 * de la cuenta). El esquema canónico database/schema.sql lo refleja. Idempotente.
 * Solo PostgreSQL.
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
            ALTER TABLE tickets ADD COLUMN IF NOT EXISTS tenant_account_id uuid NULL REFERENCES tenant_accounts(id);

            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'tickets_tenant_account_requires_customer') THEN
                    ALTER TABLE tickets ADD CONSTRAINT tickets_tenant_account_requires_customer
                        CHECK (tenant_account_id IS NULL OR customer_id IS NOT NULL);
                END IF;
            END $$;

            CREATE INDEX IF NOT EXISTS tickets_tenant_account_idx
                ON tickets (organization_id, tenant_account_id, created_at DESC)
                WHERE tenant_account_id IS NOT NULL AND deleted_at IS NULL;
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DROP INDEX IF EXISTS tickets_tenant_account_idx;
            ALTER TABLE tickets DROP CONSTRAINT IF EXISTS tickets_tenant_account_requires_customer;
            ALTER TABLE tickets DROP COLUMN IF EXISTS tenant_account_id;
        SQL);
    }
};
