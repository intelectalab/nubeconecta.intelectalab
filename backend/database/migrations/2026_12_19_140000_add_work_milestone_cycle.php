<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §30 (Tramo 6, RN-WRK-001 a RN-WRK-004): el ciclo del hito necesita, en el proyecto, los días de soporte por fase y
 * los meses de soporte tras la salida en vivo de su propuesta. Idempotente. Solo PostgreSQL. El canónico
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
            ALTER TABLE work_projects ADD COLUMN IF NOT EXISTS support_days_per_phase integer NULL CHECK (support_days_per_phase >= 0);
            ALTER TABLE work_projects ADD COLUMN IF NOT EXISTS golive_support_months integer NULL CHECK (golive_support_months >= 0);
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            ALTER TABLE work_projects DROP COLUMN IF EXISTS support_days_per_phase;
            ALTER TABLE work_projects DROP COLUMN IF EXISTS golive_support_months;
            SQL);
    }
};
