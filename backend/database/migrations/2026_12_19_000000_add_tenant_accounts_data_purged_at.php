<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Offboarding del inquilino (RN-TEN-010/012, Tramo 3): marca de "ya purgado" para que
 * PurgeClosedTenants sea idempotente. database/schema.sql lo refleja. Solo PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE tenant_accounts ADD COLUMN IF NOT EXISTS data_purged_at timestamptz NULL');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE tenant_accounts DROP COLUMN IF EXISTS data_purged_at');
    }
};
