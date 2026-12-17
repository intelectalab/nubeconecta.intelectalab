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

    public function test_default_has_banner_and_no_third_party_scripts(): void
    {
        config()->set('hub.commercial.analytics.ga4_id', '');
        config()->set('hub.commercial.analytics.meta_pixel_id', '');

        $this->get('/')->assertOk()
            ->assertSee('id="cookie-consent"', false)
            ->assertSee('Aceptar')
            ->assertSee('Rechazar')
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
        // El cargador solo se invoca tras aceptar (almacenado o al pulsar Aceptar)...
        $this->assertStringContainsString("stored === 'accepted'", $html);
        $this->assertStringContainsString("choice === 'accepted'", $html);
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
