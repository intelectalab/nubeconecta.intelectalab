<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\SiteTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Tramo 4: enrutado por host. Cuando el host es el subdominio (o el dominio propio) de un
 * inquilino con sitio PUBLICADO, la raíz sirve su sitio comercial en vez de redirigir al
 * panel. Gobernado por `hub.tenancy.serve_tenant_sites` (apagado hasta tener wildcard).
 */
final class TenantSiteHostTest extends IdentityTestCase
{
    private const BASE = 'sites.test';

    private string $tenantOrgId;

    private SiteTemplateInstall $install;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.tenancy.base_domain' => self::BASE]);

        // Catálogo de plantillas (de la operadora) y una versión publicada.
        $operatorOrgId = (string) DB::table('organizations')->where('kind', 'operator')->value('id');
        app(CurrentOrganization::class)->set($operatorOrgId);
        $this->seed(SiteTemplateSeeder::class);
        $version = SiteTemplateVersion::query()->where('status', 'published')->firstOrFail();

        // Inquilino con subdominio 'acme' + marca (dominio propio 'mitienda.test') + instalación.
        $this->tenantOrgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'id' => $this->tenantOrgId, 'name' => 'Acme Hosting', 'slug' => 'acme-hosting',
            'subdomain' => 'acme', 'kind' => 'tenant', 'is_operator' => false, 'status' => 'active',
        ]);

        app(CurrentOrganization::class)->set($this->tenantOrgId);
        $entityId = (string) Str::uuid();
        DB::table('legal_entities')->insert(['id' => $entityId, 'organization_id' => $this->tenantOrgId, 'legal_name' => 'Acme', 'tax_id' => '20100000009']);
        $brandId = (string) Str::uuid();
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $this->tenantOrgId, 'code' => 'acme',
            'name' => 'Acme Nube', 'domain' => 'mitienda.test',
            'default_legal_entity_id' => $entityId, 'status' => 'active', 'locale' => 'es',
        ]);

        $this->install = app(SiteTemplateService::class)->createInstall($brandId, $version, 'host-test');
    }

    private function publish(): void
    {
        $this->install->forceFill([
            'content' => ['portada' => ['titulo' => 'Borrador Acme']],
            'published_content' => ['portada' => ['titulo' => 'Bienvenido a Acme Nube']],
            'content_published_at' => now(),
        ])->save();
    }

    public function test_tenant_subdomain_serves_the_published_site_when_flag_on(): void
    {
        config(['hub.tenancy.serve_tenant_sites' => true]);
        $this->publish();

        $res = $this->get('http://acme.'.self::BASE.'/')->assertOk();
        $res->assertSee('Bienvenido a Acme Nube');
        $res->assertSee('Acme Nube');
        $res->assertDontSee('Borrador Acme');
    }

    public function test_tenant_custom_domain_serves_the_published_site_when_flag_on(): void
    {
        config(['hub.tenancy.serve_tenant_sites' => true]);
        $this->publish();

        $this->get('http://mitienda.test/')
            ->assertOk()
            ->assertSee('Bienvenido a Acme Nube');
    }

    public function test_tenant_subdomain_without_published_site_redirects_to_panel(): void
    {
        config(['hub.tenancy.serve_tenant_sites' => true]);
        // Sin publicar (content_published_at null).

        $this->get('http://acme.'.self::BASE.'/')->assertRedirect('/admin/');
    }

    public function test_flag_off_keeps_redirecting_tenant_host_to_panel(): void
    {
        config(['hub.tenancy.serve_tenant_sites' => false]);
        $this->publish();

        $this->get('http://acme.'.self::BASE.'/')->assertRedirect('/admin/');
    }

    public function test_panel_host_always_redirects_to_panel(): void
    {
        config(['hub.tenancy.serve_tenant_sites' => true]);
        $this->publish();

        $this->get('http://panel.'.self::BASE.'/')->assertRedirect('/admin/');
    }

    public function test_operator_host_is_unaffected_and_shows_the_landing(): void
    {
        config(['hub.tenancy.serve_tenant_sites' => true]);
        $this->publish();

        $res = $this->get('http://www.'.self::BASE.'/')->assertOk();
        $res->assertDontSee('Bienvenido a Acme Nube');
    }
}
