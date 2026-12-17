<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Modules\Blog\Models\BlogPost;
use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use Tests\Feature\Identity\IdentityTestCase;

/** Corte de WordPress (F4): páginas legales, redirecciones 301, sitemap y robots. */
final class LandingF4Test extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withHeaders(['Accept' => 'text/html', 'Origin' => null, 'Referer' => null]);
        app(CurrentOrganization::class)->set((string) Organization::query()->operators()->orderBy('created_at')->value('id'));
    }

    public function test_legal_pages_render_title_and_contact_email(): void
    {
        $mail = config('hub.commercial.contact_email') ?: 'soporte@nubeconecta.com';
        foreach ([
            '/politica-de-privacidad' => 'Política de privacidad',
            '/terminos-y-condiciones' => 'Términos y condiciones',
            '/reembolsos-y-cancelaciones' => 'Reembolsos y cancelaciones',
        ] as $path => $title) {
            $this->get($path)->assertOk()->assertSee($title)->assertSee($mail);
        }
        // El Libro de Reclamaciones ya no es una página legal estática: es el formulario
        // virtual (cubierto a fondo por LandingComplaintTest).
        $this->get('/libro-de-reclamaciones')->assertOk()
            ->assertSee('Libro de Reclamaciones')
            ->assertSee('name="complaint_type"', false);
    }

    public function test_legal_pages_are_final_not_provisional(): void
    {
        $this->get('/politica-de-privacidad')->assertOk()
            ->assertSee('Responsable del tratamiento')->assertSee('Tus derechos')->assertDontSee('revisión legal');
        $this->get('/terminos-y-condiciones')->assertOk()
            ->assertSee('Ley aplicable y reclamos')->assertDontSee('revisión legal');
        $this->get('/reembolsos-y-cancelaciones')->assertOk()
            ->assertSee('Suscripción anual')->assertDontSee('revisión legal');
    }

    public function test_old_wordpress_urls_redirect_301(): void
    {
        $ap = rtrim((string) (config('hub.commercial.alojamientoplus_url') ?: 'https://alojamientoplus.com'), '/');
        $this->get('/hosting')->assertStatus(301)->assertHeader('Location', $ap);
        $this->get('/hosting/')->assertStatus(301)->assertHeader('Location', $ap);
        $this->get('/comprar/')->assertStatus(301)->assertRedirect(route('landing.precios'));
        $this->get('/soporte')->assertStatus(301)->assertRedirect(route('landing.ayuda'));
        $this->get('/inicio')->assertStatus(301)->assertRedirect(url('/'));
        $this->get('/2026/10/28/hello-world/')->assertStatus(301)->assertRedirect(route('landing.blog'));
    }

    public function test_sitemap_lists_pages_and_posts(): void
    {
        $p = new BlogPost;
        $p->forceFill([
            'author_name' => 'Equipo', 'title' => 'Mi post', 'slug' => 'mi-post', 'excerpt' => 'x', 'body' => '<p>x</p>',
            'status' => 'published', 'published_at' => now()->subMinute(),
        ])->save();

        $res = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('xml', (string) $res->headers->get('Content-Type'));
        $xml = $res->getContent();
        $this->assertStringContainsString('/precios', $xml);
        $this->assertStringContainsString('/blog/mi-post', $xml);
        $this->assertStringContainsString('/libro-de-reclamaciones', $xml);
    }

    public function test_robots_points_to_sitemap(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Disallow: /admin', false)
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false);
    }
}
