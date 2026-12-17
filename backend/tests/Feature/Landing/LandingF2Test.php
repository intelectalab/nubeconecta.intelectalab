<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Modules\Identity\Models\Organization;
use App\Modules\Support\Models\KbArticle;
use App\Modules\Support\Models\KbCategory;
use App\Modules\Tenancy\Mail\TenantSignupVerificationMail;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantSignup;
use App\Modules\Tenancy\Services\TenantSignupService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

/** Web comercial F2 (parcial): registro de inquilinos, verificación de correo y centro de ayuda. */
final class LandingF2Test extends IdentityTestCase
{
    private string $operatorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Navegación web normal (HTML), no SPA/JSON.
        $this->withHeaders(['Accept' => 'text/html', 'Origin' => null, 'Referer' => null]);

        $this->operatorId = (string) Organization::query()->operators()->orderBy('created_at')->value('id');
        app(CurrentOrganization::class)->set($this->operatorId);

        SaasPlan::query()->create([
            'code' => 'crece', 'name' => 'Plan Crece', 'price_minor' => 9900, 'currency' => 'PEN',
            'max_customers' => 500, 'is_public' => true, 'sort_order' => 1, 'status' => 'active',
        ]);
        SaasPlan::query()->create(['code' => 'oculto', 'name' => 'Plan Oculto', 'is_public' => false, 'status' => 'active']);

        $cat = KbCategory::query()->create(['name' => 'Primeros pasos', 'slug' => 'primeros-pasos', 'visibility' => 'public']);
        $this->article($cat, 'Cómo crear tu primera factura', 'crear-factura', 'public', '<p>Paso uno <script>alert(1)</script><a href="javascript:x" onclick="x()">mal</a></p>');
        $this->article($cat, 'Nota interna de cobranza', 'nota-interna', 'internal', '<p>secreto</p>');
    }

    private function article(KbCategory $cat, string $title, string $slug, string $visibility, string $body): KbArticle
    {
        $a = new KbArticle;
        $a->forceFill([
            'kb_category_id' => $cat->id, 'title' => $title, 'slug' => $slug, 'body' => $body,
            'visibility' => $visibility, 'status' => 'published', 'published_at' => now(),
        ])->save();

        return $a;
    }

    /** @return array<string,mixed> */
    private function payload(array $over = []): array
    {
        return array_merge([
            'company_name' => 'Andes Cloud', 'contact_name' => 'Ana Pérez', 'contact_email' => 'ana@andes.pe',
            'contact_phone' => '+51987654321', 'country' => 'PE', 'customer_count_range' => 'lt_100',
            'subdomain' => 'andescloud', 'billing_cycle' => 'monthly', 'accept_terms' => '1',
        ], $over);
    }

    public function test_registro_form_shows_public_plans_and_preselects(): void
    {
        $plan = SaasPlan::query()->where('code', 'crece')->first();
        $html = $this->get('/registro?plan=crece')->assertOk()->getContent();

        $this->assertStringContainsString('Plan Crece', $html);
        $this->assertStringNotContainsString('Plan Oculto', $html);
        $this->assertMatchesRegularExpression('/value="'.$plan->id.'"\s+selected/', $html);
    }

    public function test_registro_store_creates_signup_and_confirms(): void
    {
        Mail::fake();

        $this->post('/registro', $this->payload())
            ->assertOk()
            ->assertSee('Revisa tu correo');

        $this->assertDatabaseHas('tenant_signups', ['subdomain' => 'andescloud', 'contact_email' => 'ana@andes.pe', 'status' => 'email_pending']);
        Mail::assertQueued(TenantSignupVerificationMail::class);
    }

    public function test_registro_store_rejects_reserved_and_invalid_subdomain(): void
    {
        Mail::fake();

        $this->from('/registro')->post('/registro', $this->payload(['subdomain' => 'admin']))
            ->assertRedirect('/registro')->assertSessionHasErrors('subdomain');
        $this->from('/registro')->post('/registro', $this->payload(['subdomain' => 'Mal Nombre!']))
            ->assertRedirect('/registro')->assertSessionHasErrors('subdomain');

        $this->assertDatabaseCount('tenant_signups', 0);
    }

    public function test_registro_store_duplicate_subdomain_gives_clear_error(): void
    {
        Mail::fake();
        $this->post('/registro', $this->payload())->assertOk();

        $this->from('/registro')->post('/registro', $this->payload(['contact_email' => 'otra@x.pe']))
            ->assertRedirect('/registro')->assertSessionHasErrors('subdomain');
    }

    public function test_subdominio_check_returns_availability(): void
    {
        $this->getJson('/registro/subdominio?valor=libre123')->assertOk()->assertJson(['available' => true]);
        $this->getJson('/registro/subdominio?valor=admin')->assertOk()->assertJson(['available' => false, 'reason' => 'reserved']);
    }

    public function test_verificar_with_valid_token_confirms_account(): void
    {
        Mail::fake();
        \Illuminate\Support\Facades\Bus::fake();
        $this->post('/registro', $this->payload())->assertOk();
        $signup = TenantSignup::query()->where('subdomain', 'andescloud')->firstOrFail();
        $token = app(TenantSignupService::class)->makeVerificationToken($signup);

        $this->get('/verificar?token='.urlencode($token))->assertOk()->assertSee('Cuenta confirmada')->assertSee('Entrar al panel');
        $this->assertNotNull($signup->refresh()->email_verified_at);
    }

    public function test_verificar_with_tampered_token_shows_error_not_500(): void
    {
        $this->get('/verificar?token=abc.123.zzz')->assertOk()->assertSee('No pudimos confirmar tu correo');
        $this->get('/verificar')->assertOk()->assertSee('No pudimos confirmar tu correo');
    }

    public function test_ayuda_lists_public_articles_only(): void
    {
        $this->get('/ayuda')->assertOk()
            ->assertSee('Cómo crear tu primera factura')
            ->assertDontSee('Nota interna de cobranza');

        $this->get('/ayuda?q=factura')->assertOk()->assertSee('Cómo crear tu primera factura');
        $this->get('/ayuda?q=inexistente')->assertOk()->assertSee('No encontramos resultados');
    }

    public function test_ayuda_articulo_public_ok_and_sanitized_internal_404(): void
    {
        $html = $this->get('/ayuda/crear-factura')->assertOk()->assertSee('Paso uno')->getContent();
        // El saneado XSS se verifica sobre el cuerpo del artículo (<article>…</article>, que
        // contiene {!! $body !!}), no sobre todo el documento: el layout global incluye
        // legítimamente el script del banner de cookies, fuera del <article>.
        $start = strpos($html, '<article');
        $article = substr($html, $start, strpos($html, '</article>') - $start);
        $this->assertStringNotContainsString('<script', $article);
        $this->assertStringNotContainsString('onclick', $article);
        $this->assertStringNotContainsString('javascript:', $article);

        $this->get('/ayuda/nota-interna')->assertNotFound();
        $this->get('/ayuda/no-existe')->assertNotFound();
    }
}
