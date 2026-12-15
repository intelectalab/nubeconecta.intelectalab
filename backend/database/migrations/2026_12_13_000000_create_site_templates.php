<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plantillas de sitio por segmento (M-WCN §15 / docs/00 §28): biblioteca de plantillas,
 * sus versiones con manifiesto y paquete, e instalaciones por marca con vista previa y
 * publicación. Los sitios los renderiza NubeConecta con la marca del cliente (Blade, el
 * mismo motor que la web comercial); NO se usa WordPress. El esquema canónico
 * database/schema.sql lo refleja. Modo manual: el administrador avanza los estados y al
 * publicar fija la URL del sitio. Idempotente. Solo PostgreSQL.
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
            CREATE TABLE IF NOT EXISTS site_templates (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                code             text NOT NULL,
                name             text NOT NULL,
                segment          text NOT NULL CHECK (segment IN ('smb_b2b','cloud_vps','entrepreneurs','education','agency','enterprise')),
                description      text NULL,
                preview_file_id  uuid NULL,
                status           text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published','retired')),
                sort_order       integer NOT NULL DEFAULT 0,
                version          integer NOT NULL DEFAULT 1,
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                deleted_at timestamptz NULL
            );
            CREATE UNIQUE INDEX IF NOT EXISTS site_templates_org_code_live ON site_templates (organization_id, code) WHERE deleted_at IS NULL;
            CREATE INDEX IF NOT EXISTS site_templates_segment_idx ON site_templates (organization_id, segment, status);

            CREATE TABLE IF NOT EXISTS site_template_versions (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                site_template_id uuid NOT NULL REFERENCES site_templates(id),
                version_label    text NOT NULL,
                manifest         jsonb NOT NULL DEFAULT '{}'::jsonb,
                package_file_id  uuid NULL,
                changelog        text NULL,
                status           text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published','superseded')),
                published_at     timestamptz NULL,
                published_by     uuid NULL,
                version          integer NOT NULL DEFAULT 1,
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE UNIQUE INDEX IF NOT EXISTS site_template_versions_label_uq ON site_template_versions (site_template_id, version_label);
            CREATE UNIQUE INDEX IF NOT EXISTS site_template_versions_one_published ON site_template_versions (site_template_id) WHERE status = 'published';

            CREATE TABLE IF NOT EXISTS site_template_installs (
                id                       uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id          uuid NOT NULL REFERENCES organizations(id),
                brand_id                 uuid NOT NULL REFERENCES brands(id),
                site_template_version_id uuid NOT NULL REFERENCES site_template_versions(id),
                published_url            text NULL,
                brand_theme_version_id   uuid NULL,
                status                   text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','provisioning','preview_ready','published','failed','cancelled')),
                preview_url              text NULL,
                steps                    jsonb NOT NULL DEFAULT '[]'::jsonb,
                attempts                 integer NOT NULL DEFAULT 0,
                error_message            text NULL,
                started_at               timestamptz NULL,
                finished_at              timestamptz NULL,
                published_at             timestamptz NULL,
                idempotency_key          text NULL,
                version                  integer NOT NULL DEFAULT 1,
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL
            );
            CREATE UNIQUE INDEX IF NOT EXISTS site_template_installs_idem_uq ON site_template_installs (organization_id, idempotency_key) WHERE idempotency_key IS NOT NULL;
            CREATE INDEX IF NOT EXISTS site_template_installs_brand_idx ON site_template_installs (organization_id, brand_id, status);
            SQL);

        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared(<<<'SQL'
                GRANT SELECT, INSERT, UPDATE, DELETE ON site_templates TO hub_app;
                GRANT SELECT, INSERT, UPDATE, DELETE ON site_template_versions TO hub_app;
                GRANT SELECT, INSERT, UPDATE, DELETE ON site_template_installs TO hub_app;
                SQL);
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared('DROP TABLE IF EXISTS site_template_installs; DROP TABLE IF EXISTS site_template_versions; DROP TABLE IF EXISTS site_templates;');
        }
    }
};
