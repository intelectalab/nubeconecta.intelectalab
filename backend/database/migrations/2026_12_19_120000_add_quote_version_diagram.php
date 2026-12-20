<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * §30 / RN-SAL-013 (Tramo 4): plano subido de la propuesta de proyecto, congelado con la
 * versión (`quote_versions.diagram_file_id`). Idempotente. Solo PostgreSQL.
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

        $db->unprepared('ALTER TABLE quote_versions ADD COLUMN IF NOT EXISTS diagram_file_id uuid NULL REFERENCES files(id)');
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared('ALTER TABLE quote_versions DROP COLUMN IF EXISTS diagram_file_id');
    }
};
