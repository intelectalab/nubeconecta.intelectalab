<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Connectors\UnconfiguredContaboConnector;
use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Inventory\Models\HostingNode;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Support\HostingAwareProvisioner;
use App\Modules\Services\Support\ManualProvisioner;
use App\Modules\Services\Support\VpsProvisioner;
use App\Modules\Vault\Services\VaultService;
use App\Modules\Services\Support\WhmProvisioner;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;

/** Gateway en memoria: registra las llamadas y devuelve el resultado configurado. */
final class FakeWhmGateway implements WhmGateway
{
    /** @var list<array<string, mixed>> */
    public array $created = [];

    public bool $ok = true;

    public function createAccount(array $params): array
    {
        $this->created[] = $params;

        return $this->ok ? ['ok' => true, 'external_id' => $params['username']] : ['ok' => false, 'error' => 'boom'];
    }

    public function suspendAccount(string $username): array { return ['ok' => true]; }

    public function unsuspendAccount(string $username): array { return ['ok' => true]; }

    public function changePackage(string $username, string $package): array { return ['ok' => true]; }

    public function terminateAccount(string $username): array { return ['ok' => true]; }

    public function accountSummary(string $username): ?array { return null; }

    public function createUserSession(string $username, string $service = 'cpaneld'): array { return ['ok' => true, 'url' => 'https://fake.test/cpsess/']; }
}

final class WhmProvisionerTest extends SalesFlowTestCase
{
    private function node(string $name, array $over = []): string
    {
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => $name])->assertCreated()->json('data.id');

        return $this->postJson('/api/v1/admin/hosting-nodes', $over + ['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => "{$name}.example.test"])->assertCreated()->json('data.id');
    }

    private function hostingService(?string $preferredNode = null, string $domain = 'Mi-Tienda.example.test'): Service
    {
        $spec = ['whm_package' => 'plan-basico'] + ($preferredNode ? ['preferred_node_id' => $preferredNode] : []);
        $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/hosting-spec", $spec)->assertSuccessful();
        // El dominio se captura en el pedido (checkout) y llega al servicio vía custom.order.domain.
        $this->approvedOrder(null, [['plan_id' => $this->monthly, 'quantity' => 1, 'config' => ['domain' => $domain]]]);

        return Service::query()->where('product_id', $this->hostingProduct)->firstOrFail();
    }

    public function test_creates_account_on_least_loaded_node_and_links_service(): void
    {
        $busy = $this->node('busy', ['accounts_limit' => 10, 'accounts_used' => 8]);
        $free = $this->node('free', ['accounts_limit' => 10, 'accounts_used' => 1]);
        $service = $this->hostingService();
        $whm = new FakeWhmGateway;

        $result = (new WhmProvisioner(new FakeOrgGateways(whm: $whm)))->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('whm', $result['connector']);
        $this->assertCount(1, $whm->created);
        $this->assertSame('plan-basico', $whm->created[0]['plan']);
        $this->assertSame('mi-tienda.example.test', $whm->created[0]['domain']);
        $this->assertSame('mitienda', $whm->created[0]['username']);
        $this->assertGreaterThanOrEqual(20, strlen($whm->created[0]['password']));
        $account = HostingAccount::query()->where('service_id', $service->id)->firstOrFail();
        $this->assertSame($free, $account->hosting_node_id);
        $this->assertNotSame($busy, $account->hosting_node_id);
        $this->assertSame(2, HostingNode::query()->findOrFail($free)->accounts_used);

        // Idempotente: reintentar no crea otra cuenta.
        (new WhmProvisioner(new FakeOrgGateways(whm: $whm)))->provision($service);
        $this->assertCount(1, $whm->created);
    }

    public function test_preferred_node_wins_and_username_collision_gets_suffix(): void
    {
        $this->node('other', ['accounts_limit' => 10, 'accounts_used' => 0]);
        $preferred = $this->node('pref', ['accounts_limit' => 10, 'accounts_used' => 5]);
        $service = $this->hostingService($preferred);
        $user = Service::query()->first()->customer_id;
        $node = HostingNode::query()->findOrFail($preferred);
        $taken = new HostingAccount;
        $taken->forceFill(['hosting_node_id' => $node->id, 'username' => 'mitienda', 'primary_domain' => 'otro.example.test', 'customer_id' => $user, 'status' => 'active'])->save();

        $whm = new FakeWhmGateway;
        $this->assertSame('succeeded', (new WhmProvisioner(new FakeOrgGateways(whm: $whm)))->provision($service)['status']);

        $this->assertSame('mitienda2', $whm->created[0]['username']);
        $this->assertSame($preferred, HostingAccount::query()->where('service_id', $service->id)->value('hosting_node_id'));
    }

    public function test_failures_return_failed_without_exceptions_or_rows(): void
    {
        $service = $this->hostingService();
        $whm = new FakeWhmGateway;

        // Sin nodo con cupo.
        $this->assertSame('failed', (new WhmProvisioner(new FakeOrgGateways(whm: $whm)))->provision($service)['status']);
        $this->assertCount(0, $whm->created);

        // WHM rechaza.
        $this->node('n1', ['accounts_limit' => 5]);
        $whm->ok = false;
        $result = (new WhmProvisioner(new FakeOrgGateways(whm: $whm)))->provision($service);
        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('boom', $result['message']);
        $this->assertSame(0, HostingAccount::query()->count());

        // Sin dominio.
        $service->forceFill(['custom' => []])->save();
        $this->assertSame('failed', (new WhmProvisioner(new FakeOrgGateways(whm: $whm)))->provision($service->refresh())['status']);
    }

    public function test_without_org_whm_account_falls_back_to_manual(): void
    {
        $this->node('n1', ['accounts_limit' => 5]);
        $service = $this->hostingService();

        // La organización del servicio no tiene cuenta WHM propia habilitada → el provisioner
        // cae a MANUAL (connector null) en vez de usar credenciales de otra org o globales.
        $result = (new WhmProvisioner(new FakeOrgGateways))->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertNull($result['connector']);
        $this->assertSame(0, HostingAccount::query()->count());
    }

    public function test_router_uses_manual_unless_driver_is_whm_and_product_has_package(): void
    {
        $this->node('n1', ['accounts_limit' => 5]);
        $service = $this->hostingService();
        $whm = new FakeWhmGateway;
        $router = new HostingAwareProvisioner(new ManualProvisioner, new WhmProvisioner(new FakeOrgGateways(whm: $whm)), new VpsProvisioner(new FakeOrgGateways(vps: new UnconfiguredContaboConnector), app(VaultService::class)));

        config(['hub.provisioning.hosting.driver' => 'manual']);
        $this->assertNull($router->provision($service)['connector']);
        $this->assertCount(0, $whm->created);

        config(['hub.provisioning.hosting.driver' => 'whm']);
        $this->assertSame('whm', $router->provision($service)['connector']);
        $this->assertCount(1, $whm->created);

        // Producto sin paquete WHM (horas de desarrollo): sigue manual aunque el driver sea whm.
        $other = Service::query()->where('product_id', '!=', $this->hostingProduct)->first();
        if ($other !== null) {
            $this->assertNull($router->provision($other)['connector']);
        }
        $this->assertGreaterThan(0, DB::table('hosting_accounts')->count());
    }

    private function orderedHostingService(?string $domain): Service
    {
        $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/hosting-spec", ['whm_package' => 'plan-basico'])->assertSuccessful();
        $line = ['plan_id' => $this->monthly, 'quantity' => 1] + ($domain !== null ? ['config' => ['domain' => $domain]] : []);
        $this->approvedOrder(null, [$line]);

        return Service::query()->where('product_id', $this->hostingProduct)->firstOrFail();
    }

    public function test_order_line_domain_reaches_service_and_whm_creates_account(): void
    {
        $this->node('n1', ['accounts_limit' => 5]);
        $service = $this->orderedHostingService('  Tienda-Pedido.Example.TEST ');
        $this->assertSame('tienda-pedido.example.test', $service->custom['order']['domain']);

        config(['hub.provisioning.hosting.driver' => 'whm']);
        $whm = new FakeWhmGateway;
        $router = new HostingAwareProvisioner(new ManualProvisioner, new WhmProvisioner(new FakeOrgGateways(whm: $whm)), new VpsProvisioner(new FakeOrgGateways(vps: new UnconfiguredContaboConnector), app(VaultService::class)));
        $result = $router->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('tienda-pedido.example.test', $whm->created[0]['domain']);
        $this->assertSame('tiendapedido', $whm->created[0]['username']);
        $this->assertSame(1, HostingAccount::query()->where('service_id', $service->id)->count());
        $router->provision($service);
        $this->assertCount(1, $whm->created);
    }

    public function test_hosting_order_without_domain_is_rejected(): void
    {
        $this->node('n1', ['accounts_limit' => 5]);
        $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/hosting-spec", ['whm_package' => 'plan-basico'])->assertSuccessful();

        // Un producto de hosting exige el dominio en el pedido (captura en checkout); sin él, 422.
        $res = $this->postJson('/api/v1/admin/orders', ['customer_id' => $this->rucCustomer, 'items' => [['plan_id' => $this->monthly, 'quantity' => 1]]], $this->key());
        $this->assertProblem($res, 422, 'validation_failed');
        $this->assertArrayHasKey('items.0.domain', $res->json('errors') ?? []);
        $this->assertSame(0, Service::query()->where('product_id', $this->hostingProduct)->count());
    }
}
