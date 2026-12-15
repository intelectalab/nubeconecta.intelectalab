<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Blog de la web comercial (Fase 3): entradas redactadas desde el panel y
 * mostradas en Blade. El esquema canónico database/schema.sql lo refleja.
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
            CREATE TABLE IF NOT EXISTS blog_posts (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                brand_id         uuid NULL REFERENCES brands(id),
                author_name      text NOT NULL,
                title            text NOT NULL,
                slug             text NOT NULL,
                excerpt          text NULL,
                body             text NOT NULL,
                cover_image_url  text NULL,
                status           text NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','published')),
                published_at     timestamptz NULL,
                meta_title       text NULL,
                meta_description text NULL,
                locale           text NOT NULL DEFAULT 'es',
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                deleted_at timestamptz NULL
            );
            CREATE UNIQUE INDEX IF NOT EXISTS blog_posts_org_locale_slug_live ON blog_posts (organization_id, locale, slug) WHERE deleted_at IS NULL;
            CREATE INDEX IF NOT EXISTS blog_posts_status_published_idx ON blog_posts (status, published_at DESC);
            CREATE INDEX IF NOT EXISTS blog_posts_slug_idx ON blog_posts (slug);
            SQL);

        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON blog_posts TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared('DROP TABLE IF EXISTS blog_posts;');
        }
    }
};
