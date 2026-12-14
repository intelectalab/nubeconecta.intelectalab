<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 2 del sitio del revendedor: la instalación guarda el CONTENIDO que el
 * inquilino edita (`content`, borrador) y la instantánea que se sirve en público
 * (`published_content`), más cuándo se publicó (`content_published_at`). El esquema
 * de campos editables vive en el manifiesto de la versión de la plantilla; aquí solo
 * se guardan los valores. No toca la máquina de estados del operador (`status`).
 * Idempotente. Solo PostgreSQL.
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
            ALTER TABLE site_template_installs
                ADD COLUMN IF NOT EXISTS content              jsonb       NOT NULL DEFAULT '{}'::jsonb,
                ADD COLUMN IF NOT EXISTS published_content    jsonb       NOT NULL DEFAULT '{}'::jsonb,
                ADD COLUMN IF NOT EXISTS content_published_at timestamptz NULL;
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared(<<<'SQL'
                ALTER TABLE site_template_installs
                    DROP COLUMN IF EXISTS content,
                    DROP COLUMN IF EXISTS published_content,
                    DROP COLUMN IF EXISTS content_published_at;
                SQL);
        }
    }
};
