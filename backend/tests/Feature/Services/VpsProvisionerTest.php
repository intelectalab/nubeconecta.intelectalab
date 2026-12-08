<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Connectors\UnconfiguredContaboConnector;
use App\Modules\Inventory\Connectors\UnconfiguredWhmConnector;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Support\HostingAwareProvisioner;
use App\Modules\Services\Support\ManualProvisioner;
use App\Modules\Services\Support\VpsProvisioner;
use App\Modules\Services\Support\WhmProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Gateway en memoria: registra las llamadas y devuelve el resultado configurado. */
final class FakeVpsGateway implements VpsGateway
{
    /** @var list<array<string, mixed>> */
    public array $created = [];

    public bool $ok = true;

    public function isConfigured(): bool { return true; }

    public function createInstance(array $params): array
    {
        $this->created[] = $params;

        return $this->ok ? ['ok' => true, 'external_id' => '203'] : ['ok' => false, 'error' => 'boom'];
    }

    public function getInstance(string $instanceId): array { return ['ok' => true, 'status' => 'running', 'ipv4' => '1.2.3.4']; }
}

final class VpsProvisionerTest extends SalesFlowTestCase
{
    private function vpsService(bool $withSpec = true, array $custom = ['os' => 'img-ubuntu']): Service
    {
        if ($withSpec) {
            $org = (string) DB::table('products')->where('id', $this->hostingProduct)->value('organization_id');
            $provider = (string) Str::uuid();
            DB::table('providers')->insert(['id' => $provider, 'organization_id' => $org, 'code' => 'contabo-t', 'name' => 'Contabo', 'type' => 'hosting']);
            $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/vps-spec", [
                'vcpu' => 4, 'ram_mb' => 8192, 'disk_gb' => 200, 'provider_id' => $provider, 'provider_plan_ref' => 'V91',
            ])->assertSuccessful();
        }
        $this->approvedOrder(null, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('product_id', $this->hostingProduct)->firstOrFail();
        $service->forceFill(['custom' => array_merge((array) $service->custom, $custom)])->save();

        return $service->refresh();
    }

    public function test_creates_instance_and_persists_instance_id(): void
    {
        $service = $this->vpsService();
        $vps = new FakeVpsGateway;

        $result = (new VpsProvisioner($vps))->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('contabo', $result['connector']);
        $this->assertSame('203', $result['external_id']);
        $this->assertCount(1, $vps->created);
        $this->assertSame('V91', $vps->created[0]['productId']);
        $this->assertSame('img-ubuntu', $vps->created[0]['imageId']);
        $this->assertSame('203', Service::query()->findOrFail($service->id)->custom['vps_instance_id']);
    }

    public function test_product_without_vps_spec_or_image_fails(): void
    {
        $vps = new FakeVpsGateway;
        $noSpec = $this->vpsService(false);
        $this->assertSame('failed', (new VpsProvisioner($vps))->provision($noSpec)['status']);
        $this->assertCount(0, $vps->created);

        $noImage = $this->vpsService(true, ['os' => '']);
        config(['hub.provisioning.vps.contabo.default_image' => '']);
        $result = (new VpsProvisioner($vps))->provision($noImage);
        $this->assertSame('failed', $result['status']);
        $this->assertCount(0, $vps->created);

        $vps->ok = false;
        $noImage->forceFill(['custom' => ['os' => 'img-1']])->save();
        $rejected = (new VpsProvisioner($vps))->provision($noImage->refresh());
        $this->assertSame('failed', $rejected['status']);
        $this->assertStringContainsString('boom', $rejected['message']);
    }

    public function test_idempotent_when_instance_already_recorded(): void
    {
        $service = $this->vpsService(true, ['os' => 'img-ubuntu', 'vps_instance_id' => '999']);
        $vps = new FakeVpsGateway;

        $result = (new VpsProvisioner($vps))->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('999', $result['external_id']);
        $this->assertCount(0, $vps->created);
    }

    public function test_router_uses_vps_only_when_driver_is_contabo(): void
    {
        $service = $this->vpsService();
        $vps = new FakeVpsGateway;
        $router = new HostingAwareProvisioner(new ManualProvisioner, new WhmProvisioner(new UnconfiguredWhmConnector), new VpsProvisioner($vps));

        config(['hub.provisioning.vps.driver' => 'manual']);
        $this->assertNull($router->provision($service)['connector']);
        $this->assertCount(0, $vps->created);

        config(['hub.provisioning.vps.driver' => 'contabo']);
        $this->assertSame('contabo', $router->provision($service)['connector']);
        $this->assertCount(1, $vps->created);

        $this->assertFalse((new UnconfiguredContaboConnector)->isConfigured());
    }
}
