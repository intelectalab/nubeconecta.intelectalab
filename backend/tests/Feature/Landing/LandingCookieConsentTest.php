<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use Tests\Feature\Identity\IdentityTestCase;

/** Banner de cookies y analítica de la landing condicionada al consentimiento. */
final class LandingCookieConsentTest extends IdentityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withHeaders(['Accept' => 'text/html', 'Origin' => null, 'Referer' => null]);
        app(CurrentOrganization::class)->set((string) Organization::query()->operators()->orderBy('created_at')->value('id'));
    }

    public function test_without_analytics_there_is_no_banner_nor_third_party_scripts(): void
    {
        config()->set('hub.commercial.analytics.ga4_id', '');
        config()->set('hub.commercial.analytics.meta_pixel_id', '');

        $this->get('/')->assertOk()
            // Sin analítica no se fija ninguna cookie de seguimiento: no hay nada que consentir.
            ->assertDontSee('id="cookie-consent"', false)
            ->assertDontSee('googletagmanager.com', false)
            ->assertDontSee('fbevents.js', false);
    }

    public function test_configured_ids_render_loader_gated_by_consent(): void
    {
        config()->set('hub.commercial.analytics.ga4_id', 'G-TEST12345');
        config()->set('hub.commercial.analytics.meta_pixel_id', '1234567890');

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('G-TEST12345', $html);
        $this->assertStringContainsString('1234567890', $html);
        $this->assertStringContainsString('id="cookie-consent"', $html);
        $this->assertStringContainsString('Aceptar', $html);
        $this->assertStringContainsString('Rechazar', $html);
        // El cargador vive en landing.js (la CSP no admite scripts en línea) y solo se invoca tras aceptar...
        $loader = (string) file_get_contents(resource_path('js/landing.js'));
        $this->assertStringContainsString("if (stored === 'accepted') { loadAnalytics(); return; }", $loader);
        $this->assertStringContainsString("if (choice === 'accepted') loadAnalytics();", $loader);
        $this->assertSame(3, substr_count($loader, 'loadAnalytics()'));
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]+src=)[^>]*>[^<]*(gtag|fbq)/i', $html);
        // ...y no hay etiquetas <script src> de terceros en el HTML inicial.
        $this->assertDoesNotMatchRegularExpression('/<script[^>]+src=["\'][^"\']*(googletagmanager|facebook)/i', $html);
    }

    public function test_invalid_ids_are_ignored(): void
    {
        config()->set('hub.commercial.analytics.ga4_id', "G-X');alert(1);//");
        config()->set('hub.commercial.analytics.meta_pixel_id', 'abc');

        $this->get('/')->assertOk()->assertDontSee('alert(1)', false)->assertDontSee('fbq(', false);
    }
}
