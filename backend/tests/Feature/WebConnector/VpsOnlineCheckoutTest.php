<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Models\Service;
use App\Modules\WebConnector\Models\WpSite;
use App\Modules\WebConnector\Services\WpSiteService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;
use Tests\Support\MercadoPagoFake;

/** Gateway VPS simulado: ofrece dos imágenes de SO; no toca ningún servidor real. */
final class OnlineFakeVpsGateway implements VpsGateway
{
    public function isConfigured(): bool { return true; }

    public function createInstance(array $params): array { return ['ok' => true, 'external_id' => '900']; }

    public function getInstance(string $instanceId): array { return ['ok' => true, 'status' => 'running', 'ipv4' => '5.6.7.8']; }

    public function listImages(): array
    {
        return ['ok' => true, 'images' => [
            ['id' => 'img-debian-12', 'label' => 'Debian 12'],
            ['id' => 'img-ubuntu-2204', 'label' => 'Ubuntu 22.04'],
        ]];
    }

    public function createSecret(string $name, string $type, string $value): array { return ['ok' => true, 'secret_id' => 901]; }
}

/**
 * VPS en línea (docs/00 §29) — el configurador estilo Hetzner vende un VPS desde la web de la marca:
 *   el visitante elige plan + sistema operativo + región; el checkout público valida la elección contra
 *   lo ofrecido, la arrastra a la factura y, al pagar, al servicio, de donde la lee el aprovisionador.
 *
 * Nunca crea un VPS real: el gateway del proveedor es un doble en memoria (regla CLAUDE.md §29) y el
 * servicio queda pendiente (sin activación automática), así que el aprovisionador no se invoca aquí.
 */
final class VpsOnlineCheckoutTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private const ORIGIN = 'https://www.vps.test';

    private const CHECKOUT = '/api/v1/public/wp/checkout';

    private const OPTIONS = '/api/v1/public/wp/checkout/vps-options';

    private string $token;

    private string $vpsPlan;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeMercadoPago();

        // Catálogo: un plan VPS que se vende en línea.
        $category = $this->postJson('/api/v1/admin/product-categories', ['code' => 'vps', 'name' => 'VPS', 'kind' => 'vps'])->assertCreated()->json('data.id');
        $product = $this->postJson('/api/v1/admin/products', ['code' => 'VPS1', 'category_id' => $category, 'brand_id' => $this->brand, 'name' => 'VPS Cloud 1', 'billing_type' => 'recurring'])->assertCreated()->json('data.id');
        $this->vpsPlan = $this->postJson('/api/v1/admin/plans', ['product_id' => $product, 'code' => 'vps-m', 'name' => 'Mensual', 'cycle' => 'monthly'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/plan-prices', ['plan_id' => $this->vpsPlan, 'currency' => 'PEN', 'price_minor' => 5000, 'effective_from' => now()->subDay()->toDateString()])->assertCreated();
        $version = $this->getJson("/api/v1/admin/products/{$product}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$product}", ['version' => $version, 'sellable_online' => true])->assertOk();

        // Ficha técnica del VPS + proveedor de origen (fixtures directos; os_options vacío = no acota las imágenes).
        $org = DB::table('organizations')->value('id');
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $providerId, 'organization_id' => $org, 'code' => 'contabo-test', 'name' => 'Contabo', 'type' => 'server',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vps_plan_specs')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $product,
            'vcpu' => 4, 'ram_mb' => 8192, 'disk_gb' => 200, 'transfer_gb' => 32000,
            'os_options' => '{}', 'is_managed' => false, 'location' => 'Europa (Alemania)', 'disk_type' => 'nvme',
            'provider_id' => $providerId, 'provider_plan_ref' => 'V91', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Sitio embebido de la marca con su clave publicable + compra en línea encendida.
        $site = WpSite::query()->create(['brand_id' => $this->brand, 'name' => 'Web VPS', 'base_url' => self::ORIGIN, 'kind' => 'embed', 'allowed_origins' => [self::ORIGIN]]);
        $site->forceFill(['status' => 'active'])->save();
        $this->token = app(WpSiteService::class)->createToken($site, 'Clave')['plain'];
        $this->setSetting('web_connector.embed.checkout_enabled', true);
        $this->setSetting('orders.online.vps.regions', [['id' => 'EU', 'label' => 'Europa']]);
        $this->setSetting('orders.online.vps.require_os', true);

        $this->app->forgetScopedInstances();

        // El proveedor de la organización expone sus imágenes de SO EN VIVO (doble en memoria).
        $this->app->bind(OrgConnectorGateways::class, fn (): FakeOrgGateways => new FakeOrgGateways(vps: new OnlineFakeVpsGateway));
    }

    /** @return array<string, string> */
    private function h(): array
    {
        return ['Authorization' => "Bearer {$this->token}", 'Origin' => self::ORIGIN];
    }

    /** @param array<string, mixed> $extra */
    private function buy(array $extra = []): array
    {
        return array_merge([
            'plan_id' => $this->vpsPlan, 'name' => 'Luis Comprador', 'email' => 'luis@vps.test',
            'doc_type' => 'dni', 'doc_number' => '45678999', 'accept_terms' => true,
            'idempotency_key' => 'vps-'.Str::random(8),
        ], $extra);
    }

    public function test_vps_options_lists_live_images_regions_and_specs(): void
    {
        $data = $this->getJson(self::OPTIONS."?plan_id={$this->vpsPlan}&currency=PEN", $this->h())->assertOk()->json('data');

        $this->assertTrue($data['is_vps']);
        $this->assertSame(4, $data['specs']['vcpu']);
        $this->assertSame(8192, $data['specs']['ram_mb']);
        $this->assertSame('Europa (Alemania)', $data['specs']['location']);
        $this->assertCount(2, $data['os_images']);
        $this->assertSame('img-debian-12', $data['os_images'][0]['id']);
        $this->assertSame([['id' => 'EU', 'label' => 'Europa']], $data['regions']);
        $this->assertTrue($data['requires_os']);
    }

    public function test_non_vps_plan_reports_no_vps_options(): void
    {
        $data = $this->getJson(self::OPTIONS."?plan_id={$this->monthly}&currency=PEN", $this->h())->assertOk()->json('data');

        $this->assertFalse($data['is_vps']);
    }

    public function test_checkout_requires_an_os_for_a_vps(): void
    {
        $this->assertProblem($this->postJson(self::CHECKOUT, $this->buy(['region' => 'EU']), $this->h()), 422, 'validation_failed');
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_checkout_rejects_an_os_not_offered(): void
    {
        $this->assertProblem($this->postJson(self::CHECKOUT, $this->buy(['os' => 'img-windows', 'region' => 'EU']), $this->h()), 422, 'validation_failed');
    }

    public function test_checkout_rejects_a_region_not_offered(): void
    {
        $this->assertProblem($this->postJson(self::CHECKOUT, $this->buy(['os' => 'img-debian-12', 'region' => 'MARTE']), $this->h()), 422, 'validation_failed');
    }

    public function test_os_and_region_reach_the_service_after_payment(): void
    {
        $this->postJson(self::CHECKOUT, $this->buy(['os' => 'img-debian-12', 'region' => 'EU']), $this->h())->assertCreated();

        $invoice = DB::table('invoices')->orderByDesc('created_at')->first();
        $this->assertSame('draft', $invoice->status);
        $custom = json_decode((string) $invoice->custom, true);
        $this->assertSame('img-debian-12', $custom['os']);
        $this->assertSame('EU', $custom['region']);

        $this->payLast('900100');
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice->id)->value('status'));

        $service = Service::query()->whereRaw("custom->>'os' = 'img-debian-12'")->firstOrFail();
        $this->assertSame('img-debian-12', $service->custom['os'] ?? null);
        $this->assertSame('EU', $service->custom['region'] ?? null);
        $this->assertSame('pending', $service->status);
    }
}
