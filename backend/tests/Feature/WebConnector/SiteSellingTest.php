<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\SiteTemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/** Una empresa elige plantilla, publica su web con varias páginas y vende con pago en línea (docs/00 §32). */
final class SiteSellingTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private const API = '/api/v1/admin/web-connector/my-site';

    private const HOST = 'http://acme.sitios.test';

    private string $org;

    private string $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeMercadoPago();
        config(['hub.tenancy.base_domain' => 'sitios.test', 'hub.tenancy.serve_tenant_sites' => true]);
        $this->org = (string) DB::table('organizations')->value('id');
        app(CurrentOrganization::class)->set($this->org);
        // Las plantillas son de la operadora; la empresa solo las ve y elige.
        DB::table('organizations')->where('id', $this->org)->update(['kind' => 'operator', 'is_operator' => true]);
        $this->seed(SiteTemplateSeeder::class);
        $this->plan = (string) SaasPlan::query()->create(['code' => 'con-web', 'name' => 'Con web', 'price_minor' => 1000, 'currency' => 'PEN', 'features' => ['site_templates'], 'status' => 'active'])->id;
        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        $this->actAs($this->makeUser(['admin'], mfa: true));
    }

    /** La misma organización pasa a ser inquilina con subdominio para servir su web. */
    private function asTenant(): void
    {
        DB::table('organizations')->where('id', $this->org)->update(['kind' => 'tenant', 'is_operator' => false, 'subdomain' => 'acme', 'saas_plan_id' => $this->plan]);
    }

    /** @return array<string, mixed> */
    private function choose(string $code, ?int $version = null): array
    {
        $id = collect($this->getJson(self::API.'/templates')->assertOk()->json('data'))->firstWhere('code', $code)['version_id'];

        return $this->putJson(self::API.'/template', array_filter(['site_template_version_id' => $id, 'version' => $version]))->assertOk()->json('data');
    }

    private function publish(string $code = 'pyme-corporativa'): SiteTemplateInstall
    {
        $site = $this->choose($code);
        $site = $this->putJson(self::API.'/content', ['version' => $site['version'], 'content' => ['portada' => ['titulo' => 'Hosting Acme'], 'nosotros' => ['texto' => 'Somos Acme.']]])->assertOk()->json('data');
        $this->asTenant();
        $this->postJson(self::API.'/publish', ['version' => $site['version']])->assertOk();

        return SiteTemplateInstall::query()->findOrFail($site['id']);
    }

    private function page(string $path): TestResponse
    {
        return $this->get(self::HOST.$path);
    }

    public function test_company_chooses_publishes_and_sells_from_its_own_site(): void
    {
        DB::table('legal_documents')->delete();
        $install = $this->publish();
        $this->assertNotNull($install->embed_key);
        $this->assertStringNotContainsString((string) $install->embed_key, (string) DB::table('audit_events')->get()->toJson());
        $site = DB::table('wp_sites')->find($install->wp_site_id);
        $this->assertSame(['embed', 'active', 'https://acme.sitios.test'], [$site->kind, $site->status, $site->base_url]);
        $this->assertNull(DB::table('wp_site_tokens')->where('wp_site_id', $site->id)->value('expires_at'));

        $home = $this->page('/')->assertOk()->assertSee('Hosting Acme')->assertSee('data-hub-comprar=', false)->assertSee('S/ 23.48');
        $this->assertStringContainsString((string) $install->embed_key, $home->getContent());
        // Sin condiciones publicadas el widget no ofrece comprar.
        $home->assertDontSee('data-condiciones=', false);
        $category = (string) DB::table('product_categories as c')->join('products as p', 'p.category_id', '=', 'c.id')->where('p.id', $this->hostingProduct)->value('c.code');
        foreach (['/planes', "/planes/{$category}", '/nosotros', '/contacto', '/libro-de-reclamaciones'] as $path) {
            $this->page($path)->assertOk();
        }
        $this->page('/no-existe')->assertStatus(404)->assertSee('No encontramos esta página');
        $this->page('/dominios')->assertStatus(404); // no vende extensiones

        // La compra: misma clave y dirección que usa la página.
        $this->setSetting('web_connector.embed.checkout_enabled', true);
        $this->app->forgetScopedInstances();
        $h = ['Authorization' => 'Bearer '.$install->embed_key, 'Origin' => 'https://acme.sitios.test'];
        $order = ['plan_id' => $this->monthly, 'name' => 'Ana Prueba', 'email' => 'ana@web.test', 'doc_type' => 'dni', 'doc_number' => '45678990', 'accept_terms' => true];
        // Sin su propio Mercado Pago no cobra: nunca se usa la cuenta de la operadora.
        $this->assertProblem($this->postJson('/api/v1/public/wp/checkout', $order, $h), 503, 'card_gateway_disabled');
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'MP', 'name' => 'Mercado Pago', 'type' => 'payment'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta de la empresa'])->assertCreated()->json('data');
        $this->mpAccount = $account['id'];
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", ['version' => $account['version'], 'connector' => 'mercadopago', 'connector_enabled' => true,
            'credentials' => ['access_token' => 'TEST-empresa', 'webhook_secret' => 'whsec-test-only']])->assertOk();
        $this->app->forgetScopedInstances();
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }
        $buy = $this->postJson('/api/v1/public/wp/checkout', $order, $h)->assertCreated()->json('data');
        $this->assertSame(2348, $buy['amount_minor']);
        $this->payLast('990001');
        $this->assertSame('paid', DB::table('invoices')->orderByDesc('created_at')->value('status'));

        // El contacto llega al embudo de ventas.
        $this->postJson('/api/v1/public/wp/forms/contacto/submissions', ['name' => 'Luis', 'email' => 'luis@web.test', 'message' => 'Quiero información del hosting', 'consent' => true], $h)->assertSuccessful();
        $this->assertSame(1, DB::table('leads')->where('email', 'luis@web.test')->count());
    }

    public function test_empty_texts_are_valid_and_clear_the_field(): void
    {
        $this->publish();
        $version = (int) $this->getJson(self::API)->json('data.version');
        $this->putJson(self::API.'/content', ['version' => $version, 'content' => ['portada' => ['titulo' => 'Hosting Acme', 'subtitulo' => ''], 'ventajas' => ['items' => [['titulo' => 'Rápido', 'texto' => ''], ['titulo' => '', 'texto' => '']]]]])
            ->assertOk()->assertJsonPath('data.content.portada.subtitulo', '')->assertJsonCount(1, 'data.content.ventajas.items');
    }

    public function test_logo_and_photo_are_shrunk_and_served_only_from_my_site(): void
    {
        Storage::fake('local');
        config(['hub.files.disk' => 'local']);
        $install = $this->publish();
        $up = fn (string $use, $file) => $this->post(self::API.'/images', ['use' => $use, 'file' => $file], ['Accept' => 'application/json']);
        $logo = $up('logo', UploadedFile::fake()->image('logo.png', 1500, 500))->assertCreated()->json('data');
        $photo = $up('photo', UploadedFile::fake()->image('local.jpg', 3000, 2000))->assertCreated()->json('data');
        $this->assertStringEndsWith('/sitio/imagen/'.$logo['id'], $logo['url']);
        $served = $this->get('/sitio/imagen/'.$logo['id'])->assertOk();
        $this->assertSame([600, 200], array_slice((array) getimagesizefromstring($served->streamedContent()), 0, 2));
        $this->assertSame(1800, getimagesizefromstring($this->get('/sitio/imagen/'.$photo['id'])->streamedContent())[0]);

        $save = function (string $id) {
            $v = (int) $this->getJson(self::API)->json('data.version');

            return $this->putJson(self::API.'/content', ['version' => $v, 'content' => ['marca' => ['logo' => $id], 'portada' => ['titulo' => 'Con foto', 'imagen' => $id]]]);
        };
        $save($logo['id'])->assertOk();
        $this->postJson(self::API.'/publish', ['version' => (int) $this->getJson(self::API)->json('data.version')])->assertOk();
        $this->page('/')->assertSee('<img src="/sitio/imagen/'.$logo['id'].'" alt="'.$install->brand->name.'"', false)->assertSee('og:image', false);

        // Un archivo interno no se publica ni se puede poner en la web.
        $ticket = (string) $this->post('/api/v1/admin/files', ['file' => UploadedFile::fake()->image('interno.png')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->get('/sitio/imagen/'.$ticket)->assertNotFound();
        $save($ticket)->assertStatus(422);
        $save((string) Str::uuid())->assertStatus(422);
        $save('')->assertOk();
        $up('logo', UploadedFile::fake()->create('hoja.pdf', 20, 'application/pdf'))->assertStatus(422);
        $this->actAs($this->makeUser(['support']));
        $up('logo', UploadedFile::fake()->image('x.png'))->assertForbidden();
    }

    public function test_changing_template_keeps_texts_and_the_public_site_until_publishing(): void
    {
        $install = $this->publish();
        DB::table('organizations')->where('id', $this->org)->update(['kind' => 'operator']);
        $site = $this->choose('cloud-pro', (int) $this->getJson(self::API)->json('data.version'));
        $this->asTenant();
        $this->assertSame(['Hosting Acme', true], [$site['content']['portada']['titulo'], $site['has_unpublished_changes']]);
        $this->page('/')->assertSee('class="claro"', false)->assertSee('"Segoe UI"', false);

        $this->postJson(self::API.'/publish', ['version' => $site['version']])->assertOk()->assertJsonPath('data.has_unpublished_changes', false);
        $this->page('/')->assertSee('class="oscuro"', false)->assertSee('Hosting Acme');
        $this->assertSame($install->embed_key, $install->refresh()->embed_key);
        $this->assertSame(1, DB::table('wp_sites')->count());
    }

    public function test_old_one_page_sites_stay_as_they_are_until_upgraded(): void
    {
        $template = DB::table('site_templates')->where('code', 'pyme-corporativa')->value('id');
        DB::table('site_template_versions')->where('site_template_id', $template)->update(['status' => 'superseded']);
        DB::table('site_template_versions')->insert(['id' => $old = (string) Str::uuid(), 'organization_id' => $this->org, 'site_template_id' => $template, 'version_label' => 'v1', 'status' => 'published', 'published_at' => now(),
            'manifest' => json_encode(['secciones' => [['key' => 'portada', 'titulo' => 'Portada', 'campos' => [['key' => 'titulo', 'label' => 'Título', 'type' => 'text', 'default' => '']]]]]), 'created_at' => now()->addMinute()]);
        $install = app(SiteTemplateService::class)->createInstall($this->brand, \App\Modules\WebConnector\Models\SiteTemplateVersion::query()->findOrFail($old), null);
        $install->forceFill(['content' => ['portada' => ['titulo' => 'Sitio antiguo']], 'published_content' => ['portada' => ['titulo' => 'Sitio antiguo']], 'content_published_at' => now()])->save();
        DB::table('site_template_versions')->where('site_template_id', $template)->where('version_label', 'v2')->delete();

        $this->seed(SiteTemplateSeeder::class);
        $this->asTenant();
        $this->page('/')->assertOk()->assertSee('Sitio antiguo')->assertDontSee('Área de clientes');
        $this->assertNotNull($this->getJson(self::API)->assertOk()->json('data.upgrade_version_id'));
    }

    public function test_readiness_says_what_is_missing(): void
    {
        $url = '/api/v1/admin/web-connector/online-sales/readiness';
        // Modo «venta en línea»: el asistente lista los pasos de la tienda web (productos, términos, interruptor).
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'onboarding.sales_mode', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode('online'), 'updated_at' => now()],
        );
        $this->app->forgetScopedInstances();
        $data = $this->getJson($url)->assertOk()->json('data');
        $done = array_column($data['items'], 'done', 'key');
        $this->assertFalse($data['ready']);
        $this->assertSame([true, true, false, false], [$done['products'], $done['tax_rate'], $done['terms'], $done['switch']]);
        $this->actAs($this->makeUser(['documentation']));
        $this->getJson($url)->assertForbidden();
        $this->putJson(self::API.'/template', ['site_template_version_id' => (string) Str::uuid()])->assertForbidden();
    }
}
