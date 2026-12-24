<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\WebConnector\Models\WpSite;
use App\Modules\WebConnector\Services\WpSiteService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/** Compra desde una web a medida con la clave publicable del widget (RN-WCN-026). */
final class EmbedCheckoutTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private const ORIGIN = 'https://www.tienda.test';

    private const URL = '/api/v1/public/wp/checkout';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeMercadoPago();
        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        $site = WpSite::query()->create(['brand_id' => $this->brand, 'name' => 'Web a medida', 'base_url' => self::ORIGIN, 'kind' => 'embed', 'allowed_origins' => [self::ORIGIN]]);
        $site->forceFill(['status' => 'active'])->save();
        $this->token = app(WpSiteService::class)->createToken($site, 'Clave')['plain'];
        $this->setSetting('web_connector.embed.checkout_enabled', true);
        $this->app->forgetScopedInstances();
    }

    /** @return array<string, string> */
    private function h(string $origin = self::ORIGIN): array
    {
        return ['Authorization' => "Bearer {$this->token}", 'Origin' => $origin];
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function buyer(array $over = []): array
    {
        return $over + ['plan_id' => $this->monthly, 'name' => 'Ana Prueba', 'email' => 'ana@comprador.test', 'doc_type' => 'dni', 'doc_number' => '45678999', 'accept_terms' => true, 'idempotency_key' => 'compra-1'];
    }

    public function test_visitor_buys_a_plan_and_the_invoice_is_issued_only_when_paid(): void
    {
        $this->getJson(self::URL.'/options', $this->h())->assertOk()->assertJsonPath('data.enabled', true)->assertJsonPath('data.domains_enabled', false)->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);
        $this->getJson(self::URL."/addons?plan_id={$this->monthly}", $this->h())->assertOk();
        $before = DB::table('invoices')->count();
        // El precio que mande el navegador no cuenta.
        $buy = $this->postJson(self::URL, $this->buyer(['price_minor' => 1, 'amount_minor' => 1]), $this->h())->assertCreated()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)->json('data');
        $this->assertStringStartsWith('https://', $buy['redirect_url']);
        $this->assertSame([2348, null], [$buy['amount_minor'], $buy['invoice_number']]);
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), '/checkout/preferences') && $r->data()['back_urls']['success'] === self::ORIGIN.'/?hub_compra=1');

        // Doble clic: la misma compra.
        $this->postJson(self::URL, $this->buyer(), $this->h())->assertCreated();
        $this->assertSame($before + 1, DB::table('invoices')->count());
        $invoice = DB::table('invoices')->orderByDesc('created_at')->first();
        $this->assertSame('draft', $invoice->status);

        $this->payLast('880001');
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice->id)->value('status'));
    }

    public function test_purchase_is_off_by_default_and_needs_terms(): void
    {
        $this->assertProblem($this->postJson(self::URL, $this->buyer(['accept_terms' => false]), $this->h()), 422, 'validation_failed');
        DB::table('settings')->where('key', 'web_connector.embed.checkout_enabled')->delete();
        Cache::flush();
        $this->app->forgetScopedInstances();
        $this->app['router']->getRoutes()->refreshNameLookups();
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }
        $this->getJson(self::URL.'/options', $this->h())->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertProblem($this->postJson(self::URL, $this->buyer(), $this->h()), 409, 'embed_checkout_disabled');
        $this->assertProblem($this->postJson(self::URL.'/coupon', ['plan_id' => $this->monthly, 'coupon_code' => 'X'], $this->h()), 409, 'embed_checkout_disabled');
        $this->assertSame(0, DB::table('payment_checkouts')->count());
    }

    public function test_other_origins_and_products_not_for_sale_are_rejected(): void
    {
        $this->postJson(self::URL, $this->buyer(), $this->h('https://copia.test'))->assertStatus(403)->assertJsonPath('code', 'origin_not_allowed');
        DB::table('products')->where('id', $this->hostingProduct)->update(['sellable_online' => false]);
        $this->assertProblem($this->postJson(self::URL, $this->buyer(), $this->h()), 422, 'validation_failed');
        $this->assertSame(0, DB::table('payment_checkouts')->count());
    }

    public function test_each_visitor_has_a_limit_of_started_purchases(): void
    {
        $this->setSetting('web_connector.embed.checkouts_per_hour', 1);
        $this->app->forgetScopedInstances();
        $this->postJson(self::URL, $this->buyer(), $this->h())->assertCreated();
        $this->postJson(self::URL, $this->buyer(['email' => 'otra@comprador.test', 'doc_number' => '45678913']), $this->h())->assertStatus(429)->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);
    }
}
