<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Macros de respuesta del Soporte (M-HLP): respuestas enlatadas que el agente
 * inserta al responder un ticket. Texto reutilizable por organización, con
 * categoría opcional y orden. El esquema canónico database/schema.sql lo refleja.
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
            CREATE TABLE IF NOT EXISTS support_macros (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                title            text NOT NULL,
                body             text NOT NULL,
                category         text NULL,
                is_active        boolean NOT NULL DEFAULT true,
                sort_order       integer NOT NULL DEFAULT 0,
                version          integer NOT NULL DEFAULT 1,
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                deleted_at timestamptz NULL
            );
            CREATE UNIQUE INDEX IF NOT EXISTS support_macros_org_title_live ON support_macros (organization_id, title) WHERE deleted_at IS NULL;
            CREATE INDEX IF NOT EXISTS support_macros_org_active_idx ON support_macros (organization_id, is_active, sort_order);
            SQL);

        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON support_macros TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared('DROP TABLE IF EXISTS support_macros;');
        }
    }
};
