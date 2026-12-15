<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * En el host del panel, la raíz redirige al SPA de administración (/admin/).
     * (La raíz del dominio comercial sirve la landing; ver TenantHomeRoutingTest.)
     */
    public function test_panel_host_root_redirects_to_admin(): void
    {
        $this->get('http://panel.nubeconecta.com/')->assertRedirect('/admin/');
    }
}
