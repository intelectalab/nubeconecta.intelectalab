<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Models\Service;
use App\Modules\WebConnector\Models\WpSite;
use App\Modules\WebConnector\Services\WpSiteService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;
use Tests\Support\MercadoPagoFake;

/** Gateway WHM simulado: registra lo que se le pide crear y devuelve éxito (no toca ningún servidor real). */
final class ProvisioningFakeWhmGateway implements WhmGateway
{
    /** @var list<array<string, mixed>> */
    public array $created = [];

    public function createAccount(array $params): array
    {
        $this->created[] = $params;

        return ['ok' => true, 'external_id' => $params['username']];
    }

    public function suspendAccount(string $username): array { return ['ok' => true]; }

    public function unsuspendAccount(string $username): array { return ['ok' => true]; }

    public function changePackage(string $username, string $package): array { return ['ok' => true]; }

    public function terminateAccount(string $username): array { return ['ok' => true]; }

    public function accountSummary(string $username): ?array { return null; }

    public function createUserSession(string $username, string $service = 'cpaneld'): array { return ['ok' => true, 'url' => 'https://fake.test/cpsess/']; }
}

/**
 * M1 — la cadena completa de la compra en línea estilo Hetzner, en dev y con WHM SIMULADO:
 *   checkout público (clave publicable) → pago (Mercado Pago sandbox) → pedido + servicio → activación
 *   automática → el conector WHM crea la cuenta de hosting con el paquete mapeado.
 *
 * Prueba que el motor ya existe y funciona de punta a punta cuando se dan las cuatro condiciones:
 *   1) el producto es `sellable_online`, 2) tiene ficha de hosting con `whm_package`,
 *   3) `hub.services.auto_activate` está activo, y 4) la organización tiene un conector WHM.
 * Nunca llama a un servidor real: el gateway WHM es un doble en memoria (regla CLAUDE.md §29).
 */
final class EmbedCheckoutProvisioningTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private const ORIGIN = 'https://www.tienda.test';

    private const URL = '/api/v1/public/wp/checkout';

    private string $token;

    private ProvisioningFakeWhmGateway $whm;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeMercadoPago();

        // 1) El plan de hosting se vende en línea.
        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();

        // 2) Ficha de hosting con paquete WHM + un nodo con capacidad.
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'nodo-1'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => 'nodo-1.example.test', 'accounts_limit' => 50, 'accounts_used' => 0])->assertCreated()->json('data.id');
        $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/hosting-spec", ['whm_package' => 'plan-basico', 'preferred_node_id' => $node])->assertSuccessful();

        // 3) Activación automática de la compra en línea (sin tarea asistida) + driver de hosting = WHM.
        config(['hub.services.auto_activate' => true, 'hub.provisioning.hosting.driver' => 'whm']);

        // Sitio embebido (web a medida) con su clave publicable + checkout en línea encendido.
        $site = WpSite::query()->create(['brand_id' => $this->brand, 'name' => 'Web a medida', 'base_url' => self::ORIGIN, 'kind' => 'embed', 'allowed_origins' => [self::ORIGIN]]);
        $site->forceFill(['status' => 'active'])->save();
        $this->token = app(WpSiteService::class)->createToken($site, 'Clave')['plain'];
        $this->setSetting('web_connector.embed.checkout_enabled', true);

        $this->app->forgetScopedInstances();

        // 4) La organización tiene conector WHM: lo inyectamos SIMULADO (closure: se reevalúa en cada
        //    resolución, sobrevive al reinicio de scope del job sync que corre el listener).
        $this->whm = new ProvisioningFakeWhmGateway;
        $whm = $this->whm;
        $this->app->bind(OrgConnectorGateways::class, fn (): FakeOrgGateways => new FakeOrgGateways(whm: $whm));
    }

    /** @return array<string, string> */
    private function h(): array
    {
        return ['Authorization' => "Bearer {$this->token}", 'Origin' => self::ORIGIN];
    }

    public function test_online_purchase_auto_provisions_a_whm_hosting_account(): void
    {
        // Un visitante compra el plan desde la web y declara su dominio.
        $buy = $this->postJson(self::URL, [
            'plan_id' => $this->monthly, 'name' => 'Ana Prueba', 'email' => 'ana@comprador.test',
            'doc_type' => 'dni', 'doc_number' => '45678999', 'domain' => 'mitienda.pe',
            'accept_terms' => true, 'idempotency_key' => 'compra-prov-1',
        ], $this->h())->assertCreated()->json('data');
        $this->assertStringStartsWith('https://', $buy['redirect_url']);

        $invoice = DB::table('invoices')->orderByDesc('created_at')->first();
        $this->assertSame('draft', $invoice->status);
        $this->assertCount(0, $this->whm->created, 'Nada se aprovisiona antes de pagar.');

        // El cliente paga en Mercado Pago (sandbox): el aviso confirma el pago.
        $this->payLast('880001');

        // La factura queda pagada.
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice->id)->value('status'));

        // Se creó el servicio y quedó ACTIVO (activación automática, no pendiente).
        $service = Service::query()->where('product_id', $this->hostingProduct)->firstOrFail();
        $this->assertSame('active', $service->status);

        // El conector WHM creó la cuenta con el paquete mapeado y el dominio del comprador.
        $this->assertCount(1, $this->whm->created);
        $this->assertSame('plan-basico', $this->whm->created[0]['plan']);
        $this->assertSame('mitienda.pe', $this->whm->created[0]['domain']);

        // Quedó enlazada en hosting_accounts, contra el servicio.
        $this->assertTrue(HostingAccount::query()->where('service_id', $service->id)->exists());

        // Y NO se abrió tarea asistida: todo el camino fue automático.
        $this->assertSame(0, (int) DB::table('tasks')->whereRaw("custom->>'source' = 'self_service_checkout'")->count());
    }
}
