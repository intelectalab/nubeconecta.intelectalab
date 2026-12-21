<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bloques de código del sitio comercial del inquilino (WebConnector, «Mi sitio»):
 * fragmentos de terceros (analítica, píxel, chat, verificación de dominio, CSS puntual)
 * que se inyectan SOLO en el sitio público publicado del inquilino, nunca en el portal,
 * el carrito ni el panel. Reproduce database/schema.sql. Idempotente (IF NOT EXISTS).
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
            CREATE TABLE IF NOT EXISTS site_code_blocks (
                id                       uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id          uuid NOT NULL REFERENCES organizations(id),
                site_template_install_id uuid NOT NULL REFERENCES site_template_installs(id) ON DELETE CASCADE,
                name                     text NOT NULL,
                kind                     text NOT NULL CHECK (kind IN ('javascript','css')),
                placement                text NOT NULL CHECK (placement IN ('head','body_end')),
                position                 integer NOT NULL DEFAULT 0,
                code                     text NOT NULL,
                is_active                boolean NOT NULL DEFAULT true,
                version                  integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE INDEX IF NOT EXISTS site_code_blocks_render_idx
                ON site_code_blocks (organization_id, site_template_install_id, is_active, placement, position);
        SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a la tabla nueva.
        // En un schema.sql fresco lo cubre el GRANT ON ALL TABLES; en BD incrementales, aquí.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON site_code_blocks TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared('DROP TABLE IF EXISTS site_code_blocks;');
    }
};
