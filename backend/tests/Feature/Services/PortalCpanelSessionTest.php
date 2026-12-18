<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Models\Service;
use Mockery;
use Mockery\MockInterface;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Portal: "Entrar a cPanel con un clic". Solo el dueño; sin cuenta de hosting => 404; fallo WHM => 502. */
final class PortalCpanelSessionTest extends SalesFlowTestCase
{
    private const URL = 'https://node.example.test:2083/cpsess1234567890/login/?session=abc';

    private function service(string $customerId): Service
    {
        $this->approvedOrder($customerId, [['plan_id' => $this->monthly, 'quantity' => 1]]);

        return Service::query()->where('customer_id', $customerId)->firstOrFail();
    }

    private function linkAccount(Service $service, string $status = 'active'): void
    {
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'n1'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => 'n1.example.test'])->assertCreated()->json('data.id');
        $account = new HostingAccount;
        $account->forceFill([
            'hosting_node_id' => $node, 'username' => 'cliente1', 'primary_domain' => 'cliente.example.test',
            'service_id' => $service->id, 'customer_id' => $service->customer_id, 'status' => $status,
        ])->save();
    }

    /** El SSO usa el gateway WHM POR ORGANIZACIÓN (whmForOrg), no el global del operador. */
    private function mockWhm(array $result, int $times = 1): void
    {
        $whm = Mockery::mock(WhmGateway::class);
        $whm->shouldReceive('createUserSession')->times($times)->with('cliente1')->andReturn($result);
        $this->mock(OrgConnectorGateways::class, function (MockInterface $m) use ($whm): void {
            $m->shouldReceive('whmForOrg')->andReturn($whm);
            $m->shouldReceive('vpsForOrg')->andReturnNull();
        });
    }

    public function test_owner_gets_session_url_without_cache(): void
    {
        $service = $this->service($this->rucCustomer);
        $this->linkAccount($service);
        $owner = $this->portalUser($this->rucCustomer, 'owner.cp@ex.test');
        $this->mockWhm(['ok' => true, 'url' => self::URL]);

        $this->actAs($owner);
        $res = $this->postJson("/api/v1/portal/services/{$service->id}/cpanel-session")->assertOk();

        $res->assertJsonPath('data.url', self::URL);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
    }

    public function test_other_customers_service_is_404(): void
    {
        $service = $this->service($this->rucCustomer);
        $this->linkAccount($service);
        $this->portalUser($this->rucCustomer, 'owner2.cp@ex.test');
        $intruder = $this->portalUser($this->dniCustomer, 'intruder.cp@ex.test');
        $this->mockWhm(['ok' => true, 'url' => self::URL], 0);

        $this->actAs($intruder);
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/cpanel-session"), 404, 'not_found');
    }

    public function test_service_without_hosting_account_is_404(): void
    {
        $service = $this->service($this->rucCustomer);
        $owner = $this->portalUser($this->rucCustomer, 'owner3.cp@ex.test');
        $this->mockWhm(['ok' => true, 'url' => self::URL], 0);

        $this->actAs($owner);
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/cpanel-session"), 404, 'no_hosting_account');
    }

    public function test_gateway_failure_is_502(): void
    {
        $service = $this->service($this->rucCustomer);
        $this->linkAccount($service);
        $owner = $this->portalUser($this->rucCustomer, 'owner4.cp@ex.test');
        $this->mockWhm(['ok' => false, 'error' => 'whm_unreachable']);

        $this->actAs($owner);
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/cpanel-session"), 502, 'cpanel_session_failed');
    }

    /** Si la ORG del servicio no tiene cuenta WHM propia, no se abre sesión (nunca se cae al WHM del operador). */
    public function test_without_org_whm_account_is_502(): void
    {
        $service = $this->service($this->rucCustomer);
        $this->linkAccount($service);
        $owner = $this->portalUser($this->rucCustomer, 'owner5.cp@ex.test');
        $this->mock(OrgConnectorGateways::class, function (MockInterface $m): void {
            $m->shouldReceive('whmForOrg')->andReturnNull();
        });

        $this->actAs($owner);
        $this->assertProblem($this->postJson("/api/v1/portal/services/{$service->id}/cpanel-session"), 502, 'cpanel_unavailable');
    }
}
