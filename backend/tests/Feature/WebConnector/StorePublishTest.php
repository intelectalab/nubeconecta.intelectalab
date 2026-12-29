<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Modules\Providers\Services\CardGatewayOnboardingService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Historia 558: publicar la tienda en un paso, solo cuando todo está listo para vender. */
final class StorePublishTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const BASE = '/api/v1/admin/web-connector/online-sales/store';

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetScopedInstances();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
    }

    public function test_status_is_not_published_and_cannot_publish_when_steps_are_missing(): void
    {
        $this->getJson(self::BASE)->assertOk()
            ->assertJsonPath('data.published', false)
            ->assertJsonPath('data.can_publish', false);
    }

    public function test_publish_is_blocked_until_everything_is_ready(): void
    {
        $this->postJson(self::BASE.'/publish', [])->assertStatus(422);
    }

    public function test_unpublish_turns_off_web_checkout(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'web_connector.embed.checkout_enabled', 'scope_type' => 'global', 'scope_id' => null],
            ['id' => (string) Str::uuid(), 'value' => json_encode(true), 'updated_at' => now(), 'created_at' => now()],
        );
        $this->app->forgetScopedInstances();

        $this->postJson(self::BASE.'/unpublish', [])->assertOk()->assertJsonPath('data.published', false);
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'store.unpublished')->exists());
    }

    public function test_publish_requires_update_permission(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser([]));
        $this->postJson(self::BASE.'/publish', [])->assertStatus(403);
    }

    public function test_publish_goes_live_when_everything_is_ready(): void
    {
        $this->makeReady();
        $this->app->forgetScopedInstances();

        $status = $this->getJson(self::BASE)->assertOk();
        $this->assertTrue((bool) $status->json('data.can_publish'), 'La tienda debería poder publicarse: '.json_encode($status->json('data.missing')));

        $res = $this->postJson(self::BASE.'/publish', [])->assertOk();
        $res->assertJsonPath('data.published', true);

        $this->assertTrue($this->settingOn('orders.online.enabled'));
        $this->assertTrue($this->settingOn('web_connector.embed.checkout_enabled'));
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'store.published')->exists());
    }

    private function settingOn(string $key): bool
    {
        $raw = DB::table('settings')->where('key', $key)->where('scope_type', 'global')->whereNull('scope_id')->value('value');

        return $raw !== null && json_decode((string) $raw) === true;
    }

    /** Deja listos los 7 pasos previos de venta en línea (todo menos el interruptor). */
    private function makeReady(): void
    {
        config([
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);

        // 1) Datos fiscales con RUC real + marca.
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Tienda SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'tienda', 'name' => 'Tienda', 'portal_domain' => 'portal.tienda.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');

        // 2) Tasa de IGV vigente.
        DB::table('tax_rates')->updateOrInsert(
            ['organization_id' => $this->org, 'code' => 'igv'],
            ['id' => (string) Str::uuid(), 'name' => 'IGV', 'country' => 'PE', 'rate_percent' => 18, 'effective_from' => now()->subYear()->toDateString(), 'effective_to' => null, 'updated_at' => now(), 'created_at' => now()],
        );

        // 3) Series de boleta y factura.
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(201);

        // 4) Mercado Pago conectado (prueba real simulada).
        Http::fake(['*users/me*' => Http::response(['id' => 1, 'site_id' => 'MPE'], 200)]);
        app(CardGatewayOnboardingService::class)->connect('TOKEN', 'SECRET');

        // 5) Producto en venta en línea (plantilla de catálogo del tramo 2).
        app(\App\Modules\Catalog\Services\StarterCatalogImporter::class)->import('hosting-reventa', $brand);

        // 6) Facturación electrónica conectada (cuenta de proveedor einvoice habilitada).
        $provider = \App\Modules\Providers\Models\Provider::query()->firstOrCreate(
            ['code' => 'einvoice'],
            ['name' => 'Facturación electrónica', 'type' => 'einvoice', 'connector' => 'nubefact', 'cost_currency' => 'PEN'],
        );
        \App\Modules\Providers\Models\ProviderAccount::create([
            'provider_id' => $provider->id, 'label' => 'Facturación electrónica', 'connector' => 'nubefact', 'connector_enabled' => true,
        ]);

        // 7) Términos publicados.
        $doc = (string) Str::uuid();
        $ver = (string) Str::uuid();
        DB::table('legal_documents')->insert(['id' => $doc, 'organization_id' => $this->org, 'brand_id' => $brand, 'kind' => 'terms', 'locale' => 'es', 'title' => 'Términos', 'slug' => 'terminos', 'published_version_id' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('legal_document_versions')->insert(['id' => $ver, 'organization_id' => $this->org, 'legal_document_id' => $doc, 'version_number' => 1, 'version_label' => 'v1', 'body' => '<p>Términos</p>', 'status' => 'published', 'legal_reviewed_by' => 'Abogado', 'legal_reviewed_at' => now(), 'effective_at' => now()->startOfDay(), 'published_at' => now(), 'published_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('legal_documents')->where('id', $doc)->update(['published_version_id' => $ver]);
    }
}
