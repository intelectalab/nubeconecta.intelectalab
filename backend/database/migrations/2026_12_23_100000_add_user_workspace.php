<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Escritorio del panel por persona: escritorio elegido y herramientas fijadas. Solo presentación,
 * sin efecto en permisos. database/schema.sql lo refleja. Solo PostgreSQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared("ALTER TABLE users ADD COLUMN IF NOT EXISTS workspace jsonb NOT NULL DEFAULT '{}'::jsonb");
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared('ALTER TABLE users DROP COLUMN IF EXISTS workspace');
        }
    }
};
