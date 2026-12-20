<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Autoservicio del inquilino (H4): cancelación programada al final del periodo pagado.
 * `cancel_at` guarda cuándo debe pasar a `cancelled`; el job diario del ciclo de vida
 * la aplica al llegar la fecha. NULL = sin cancelación programada. database/schema.sql
 * lo refleja. Solo PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE tenant_accounts ADD COLUMN IF NOT EXISTS cancel_at timestamptz NULL');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('ALTER TABLE tenant_accounts DROP COLUMN IF EXISTS cancel_at');
    }
};
