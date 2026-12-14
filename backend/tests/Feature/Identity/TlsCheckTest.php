<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Modules\Identity\Models\Organization;

/**
 * Multitenancy: el endpoint /internal/tls-check (que consulta Caddy antes de emitir
 * un certificado para <sub>.<base>) solo aprueba subdominios de inquilinos activos y
 * los hosts propios del sistema.
 */
final class TlsCheckTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
    }

    public function test_active_tenant_subdomain_is_approved(): void
    {
        Organization::query()->create(['name' => 'Cliente A', 'slug' => 'cliente-a', 'subdomain' => 'clientea', 'country' => 'PE']);

        $this->get('/internal/tls-check?domain=clientea.nubeconecta.com')->assertNoContent(204);
    }

    public function test_unknown_subdomain_is_rejected(): void
    {
        $this->get('/internal/tls-check?domain=noexiste.nubeconecta.com')->assertNoContent(404);
    }

    public function test_system_hosts_are_approved(): void
    {
        $this->get('/internal/tls-check?domain=panel.nubeconecta.com')->assertNoContent(204);
        $this->get('/internal/tls-check?domain=www.nubeconecta.com')->assertNoContent(204);
        $this->get('/internal/tls-check?domain=nubeconecta.com')->assertNoContent(204);
    }

    public function test_foreign_domain_is_rejected(): void
    {
        $this->get('/internal/tls-check?domain=evil.com')->assertNoContent(404);
        $this->get('/internal/tls-check?domain=')->assertNoContent(404);
    }

    public function test_suspended_tenant_subdomain_is_rejected(): void
    {
        $org = Organization::query()->create(['name' => 'Cliente B', 'slug' => 'cliente-b', 'subdomain' => 'clienteb', 'country' => 'PE']);
        $org->forceFill(['status' => 'suspended'])->save();

        $this->get('/internal/tls-check?domain=clienteb.nubeconecta.com')->assertNoContent(404);
    }
}
