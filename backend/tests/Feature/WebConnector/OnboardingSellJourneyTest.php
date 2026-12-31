<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Épica 549 de punta a punta: un inquilino nuevo recorre por HTTP todo el camino para
 * vender (datos fiscales → catálogo → series → IGV → Mercado Pago → facturación → términos
 * → publicar), y se comprueban los bordes: bloqueo si falta un paso, idempotencia y
 * aislamiento por organización. Verifica que todo quede cableado de verdad por las rutas.
 */
final class OnboardingSellJourneyTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const READINESS = '/api/v1/admin/web-connector/online-sales/readiness';

    private const STORE = '/api/v1/admin/web-connector/online-sales/store';

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
        // Esta jornada es la de venta en línea de punta a punta: el asistente debe pedir el set completo.
        $this->setSalesMode('online');
    }

    private function setSalesMode(string $mode): void
    {
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $this->org, 'key' => 'onboarding.sales_mode', 'scope_type' => 'global', 'scope_id' => null],
            ['value' => json_encode($mode), 'updated_at' => now()],
        );
        $this->app->forgetScopedInstances();
    }

    /** Conecta la facturación electrónica por su endpoint guiado (prueba real simulada). */
    private function connectEInvoice(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        $this->postJson('/api/v1/admin/providers/einvoice/connect', ['connector' => 'nubefact', 'credentials' => ['ruc' => '20000000001', 'route_url' => 'https://api.nubefact.com/api/v1/x', 'token' => 'T']])
            ->assertOk()->assertJsonPath('data.connected', true);
    }

    private function done(string $key): bool
    {
        $this->app->forgetScopedInstances();
        $items = $this->getJson(self::READINESS)->assertOk()->json('data.items');

        return (bool) collect($items)->firstWhere('key', $key)['done'];
    }

    private function brand(string $entity): string
    {
        return (string) $this->postJson('/api/v1/admin/brands', ['code' => 'tienda', 'name' => 'Tienda', 'portal_domain' => 'portal.tienda.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    private function legalEntity(): string
    {
        return (string) $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Tienda SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
    }

    private function setIgv(): void
    {
        DB::table('tax_rates')->updateOrInsert(
            ['organization_id' => $this->org, 'code' => 'igv'],
            ['id' => (string) Str::uuid(), 'name' => 'IGV', 'country' => 'PE', 'rate_percent' => 18, 'effective_from' => now()->subYear()->toDateString(), 'effective_to' => null, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /** Conecta Mercado Pago por su endpoint guiado (prueba real simulada). */
    private function connectMercadoPago(): void
    {
        Http::fake(['*users/me*' => Http::response(['id' => 1, 'site_id' => 'MPE'], 200)]);
        $this->postJson('/api/v1/admin/providers/card-gateway/connect', ['access_token' => 'TOKEN', 'webhook_secret' => 'SECRET'])->assertOk()->assertJsonPath('data.connected', true);
    }

    /** Crea términos desde plantilla y los publica (readiness exige publicados, no borrador). */
    private function publishTerms(string $brand): void
    {
        $res = $this->postJson('/api/v1/admin/web-connector/legal-documents/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(201);
        $this->assertSame('draft', $res->json('data.versions.0.status'));
        $id = $res->json('data.id');
        $vid = $res->json('data.versions.0.id');
        $version = $res->json('data.versions.0.version');
        $this->postJson("/api/v1/admin/web-connector/legal-documents/{$id}/versions/{$vid}/publish", [
            'version' => $version, 'legal_reviewed_by' => 'Estudio Jurídico', 'effective_at' => now()->toDateString(),
        ])->assertOk();
    }

    public function test_full_journey_from_zero_to_a_published_store(): void
    {
        putenv('STORE_DIAG=1');
        // Nada listo al empezar.
        $this->getJson(self::READINESS)->assertOk()->assertJsonPath('data.ready', false);
        $this->getJson(self::STORE)->assertOk()->assertJsonPath('data.published', false)->assertJsonPath('data.can_publish', false);

        // 1) Datos fiscales.
        $entity = $this->legalEntity();
        $this->assertTrue($this->done('legal_entity'));

        // 2) Marca + catálogo desde plantilla (tramo 2).
        $brand = $this->brand($entity);
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import', ['brand_id' => $brand])->assertSuccessful();
        $this->assertTrue($this->done('products'));

        // 3) Series en un paso (tramo 4a).
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(201)->assertJsonPath('data.created', 2);
        $this->assertTrue($this->done('series'));

        // 4) IGV (lo registra la plataforma).
        $this->setIgv();
        $this->assertTrue($this->done('tax_rate'));

        // 5) Mercado Pago (tramo 3).
        $this->connectMercadoPago();
        $this->assertTrue($this->done('gateway'));

        // 6) Facturación electrónica (tramo 4b): paso del readiness en ambos modos.
        $this->connectEInvoice();
        $this->assertTrue($this->done('einvoice'));

        // 7) Términos: la plantilla deja borrador; hay que publicarlos (tramo 4c).
        $this->postJson('/api/v1/admin/web-connector/legal-documents/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(201);
        $this->assertFalse($this->done('terms'), 'Un borrador no debería contar como términos publicados.');
        // Publica el borrador recién creado.
        $doc = DB::table('legal_documents')->where('brand_id', $brand)->where('kind', 'terms')->value('id');
        $v = DB::table('legal_document_versions')->where('legal_document_id', $doc)->orderBy('version_number')->first();
        $this->postJson("/api/v1/admin/web-connector/legal-documents/{$doc}/versions/{$v->id}/publish", [
            'version' => $v->version, 'legal_reviewed_by' => 'Estudio Jurídico', 'effective_at' => now()->toDateString(),
        ])->assertOk();
        $this->assertTrue($this->done('terms'));

        // 8) Publicar la tienda (tramo 5).
        $this->app->forgetScopedInstances();
        $store = $this->getJson(self::STORE)->assertOk();
        if ($store->json('data.can_publish') !== true) {
            $accts = DB::table('provider_accounts')->get(['id', 'organization_id', 'connector', 'connector_enabled'])->map(fn ($a) => (array) $a)->all();
            $curOrg = app(CurrentOrganization::class)->id();
            $mpId = DB::table('provider_accounts')->where('connector', 'mercadopago')->value('id');
            $secrets = DB::table('secrets')->where('owner_type', 'provider_account')->where('owner_id', $mpId)->get(['organization_id', 'is_connector_credential', 'deleted_at', 'last_rotated_at', 'kind'])->map(fn ($s) => (array) $s)->all();
            $cards = app(\App\Modules\Billing\Services\CardPaymentService::class);
            $en = $cards->enabled();
            $meth = $cards->method();
            $driver = config('hub.billing.card_gateway.driver');
            $prov = app(\App\Shared\Settings\SettingsReader::class)->get('billing.card_gateway.provider');
            $reReadiness = collect($this->getJson(self::READINESS)->json('data.items'))->firstWhere('key', 'gateway')['done'] ?? null;
            $reStore = $this->getJson(self::STORE)->json('data.missing');
            fwrite(STDERR, "\n[STORE-DIAG] missing=".json_encode($store->json('data.missing'))."\n[STORE-DIAG] testOrg=".$this->org." curOrg=".$curOrg."\n[STORE-DIAG] provider_accounts=".json_encode($accts)."\n[STORE-DIAG] mp_secrets=".json_encode($secrets)."\n[STORE-DIAG] enabled=".var_export($en, true)." method_org=".var_export($meth?->organization_id, true)." driver=".var_export($driver, true)." provider_setting=".var_export($prov, true)."\n[STORE-DIAG] reReadiness_gateway=".var_export($reReadiness, true)." reStore_missing=".json_encode($reStore)."\n");
        }
        $store->assertJsonPath('data.can_publish', true)->assertJsonPath('data.published', false);
        $this->postJson(self::STORE.'/publish', [])->assertOk()->assertJsonPath('data.published', true);

        // Ahora el readiness está completo (incluye el interruptor).
        $this->app->forgetScopedInstances();
        $this->getJson(self::READINESS)->assertOk()->assertJsonPath('data.ready', true);
        $this->assertTrue($this->done('switch'));
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'store.published')->exists());

        // 9) Despublicar apaga la venta desde la web.
        $this->app->forgetScopedInstances();
        $this->postJson(self::STORE.'/unpublish', [])->assertOk()->assertJsonPath('data.published', false);
        $this->assertFalse($this->done('switch'));
    }

    public function test_publish_is_blocked_while_terms_are_only_a_draft(): void
    {
        $entity = $this->legalEntity();
        $brand = $this->brand($entity);
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import', ['brand_id' => $brand])->assertSuccessful();
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(201);
        $this->setIgv();
        $this->connectMercadoPago();
        $this->connectEInvoice();
        // Términos SOLO en borrador (no publicados): esa es la única traba que queda.
        $this->postJson('/api/v1/admin/web-connector/legal-documents/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(201);

        $this->app->forgetScopedInstances();
        $this->getJson(self::STORE)->assertOk()->assertJsonPath('data.can_publish', false);
        $this->postJson(self::STORE.'/publish', [])->assertStatus(422);
    }

    public function test_guided_steps_are_idempotent(): void
    {
        $entity = $this->legalEntity();
        $brand = $this->brand($entity);

        // Catálogo: dos importaciones no duplican productos.
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import', ['brand_id' => $brand])->assertSuccessful();
        $count1 = DB::table('products')->where('organization_id', $this->org)->count();
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import', ['brand_id' => $brand])->assertSuccessful();
        $this->assertSame($count1, DB::table('products')->where('organization_id', $this->org)->count());

        // Series: segunda vez no crea nada.
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(201)->assertJsonPath('data.created', 2);
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(200)->assertJsonPath('data.created', 0);

        // Términos desde plantilla: segunda vez devuelve el existente.
        $first = $this->postJson('/api/v1/admin/web-connector/legal-documents/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(201)->json('data.id');
        $this->postJson('/api/v1/admin/web-connector/legal-documents/from-template', ['brand_id' => $brand, 'kind' => 'terms'])
            ->assertStatus(200)->assertJsonPath('meta.already_exists', true)->assertJsonPath('data.id', $first);
    }

    public function test_publishing_is_scoped_to_the_organization(): void
    {
        $entity = $this->legalEntity();
        $brand = $this->brand($entity);
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import', ['brand_id' => $brand])->assertSuccessful();
        $this->postJson('/api/v1/admin/document-series/suggest', [])->assertStatus(201);
        $this->setIgv();
        $this->connectMercadoPago();
        $this->connectEInvoice();
        $this->publishTerms($brand);

        $this->app->forgetScopedInstances();
        $this->postJson(self::STORE.'/publish', [])->assertOk()->assertJsonPath('data.published', true);

        // El interruptor encendido quedó guardado SOLO para esta organización (no es un ajuste global de plataforma).
        $rows = DB::table('settings')->where('key', 'web_connector.embed.checkout_enabled')->where('scope_type', 'global')->get();
        $this->assertTrue($rows->every(fn ($r) => $r->organization_id === $this->org), 'El ajuste de venta no debe escribirse fuera de la organización.');
        $this->assertTrue($rows->contains(fn ($r) => $r->organization_id === $this->org && json_decode((string) $r->value) === true));
    }
}
