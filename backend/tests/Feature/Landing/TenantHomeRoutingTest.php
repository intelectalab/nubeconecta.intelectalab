<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Modules\Identity\Models\Organization;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * La raíz (`/`) enruta por host: el dominio comercial muestra la landing; el host
 * del panel y los subdominios de inquilino van al panel de administración.
 */
final class TenantHomeRoutingTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withHeaders(['Accept' => 'text/html', 'Origin' => null, 'Referer' => null]);
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
    }

    public function test_commercial_host_serves_landing(): void
    {
        $this->get('http://www.nubeconecta.com/')->assertOk()->assertViewIs('public.inicio');
    }

    public function test_panel_host_redirects_to_admin(): void
    {
        $this->get('http://panel.nubeconecta.com/')->assertRedirect('/admin/');
    }

    public function test_active_tenant_subdomain_redirects_to_admin(): void
    {
        Organization::query()->create(['name' => 'Cliente A', 'slug' => 'cliente-a', 'subdomain' => 'clientea', 'country' => 'PE']);

        $this->get('http://clientea.nubeconecta.com/')->assertRedirect('/admin/');
    }

    public function test_unknown_subdomain_serves_landing(): void
    {
        $this->get('http://noexiste.nubeconecta.com/')->assertOk()->assertViewIs('public.inicio');
    }
}
