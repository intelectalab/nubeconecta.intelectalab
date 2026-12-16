<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Departamentos de help desk de un usuario staff (users.helpdesk_departments,
 * RN-HLP-013/014). Lo usan el aviso de ticket crítico (RN-HLP-015, historia 519)
 * para avisar a las personas del departamento y, más adelante, la asignación
 * automática (historia 88). Cada valor debe existir en helpdesk.departments.
 * El esquema canónico database/schema.sql lo refleja. Idempotente. Solo PostgreSQL.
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
            ALTER TABLE users ADD COLUMN IF NOT EXISTS helpdesk_departments jsonb NOT NULL DEFAULT '[]'::jsonb;
            CREATE INDEX IF NOT EXISTS users_helpdesk_departments_gin ON users USING gin (helpdesk_departments);
        SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            DROP INDEX IF EXISTS users_helpdesk_departments_gin;
            ALTER TABLE users DROP COLUMN IF EXISTS helpdesk_departments;
        SQL);
    }
};
