<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sitios con varias páginas y venta en línea (docs/00 §32): versión publicada propia, sitio
 * conectado con su clave publicable y dominio propio para la web. Reproduce database/schema.sql. Idempotente.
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
                ADD COLUMN IF NOT EXISTS published_version_id uuid NULL REFERENCES site_template_versions(id),
                ADD COLUMN IF NOT EXISTS wp_site_id uuid NULL REFERENCES wp_sites(id),
                ADD COLUMN IF NOT EXISTS embed_key text NULL;
            UPDATE site_template_installs SET published_version_id = site_template_version_id WHERE content_published_at IS NOT NULL AND published_version_id IS NULL;
            ALTER TABLE tenant_domains DROP CONSTRAINT IF EXISTS tenant_domains_kind_check;
            ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_kind_check CHECK (kind IN ('platform_subdomain','custom_portal','custom_panel','custom_site'));
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared(<<<'SQL'
                ALTER TABLE site_template_installs DROP COLUMN IF EXISTS published_version_id, DROP COLUMN IF EXISTS wp_site_id, DROP COLUMN IF EXISTS embed_key;
                DELETE FROM tenant_domains WHERE kind = 'custom_site';
                ALTER TABLE tenant_domains DROP CONSTRAINT IF EXISTS tenant_domains_kind_check;
                ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_kind_check CHECK (kind IN ('platform_subdomain','custom_portal','custom_panel'));
                SQL);
        }
    }
};
