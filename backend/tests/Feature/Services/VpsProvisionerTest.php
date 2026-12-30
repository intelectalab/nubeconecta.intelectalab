<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Connectors\UnconfiguredContaboConnector;
use App\Modules\Inventory\Connectors\UnconfiguredWhmConnector;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Services\Jobs\SyncVpsInstance;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Support\HostingAwareProvisioner;
use App\Modules\Services\Support\ManualProvisioner;
use App\Modules\Services\Support\VpsProvisioner;
use App\Modules\Services\Support\WhmProvisioner;
use App\Modules\Vault\Models\Secret;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;

/** Gateway en memoria: registra las llamadas y devuelve el resultado configurado. */
final class FakeVpsGateway implements VpsGateway
{
    /** @var list<array<string, mixed>> */
    public array $created = [];

    /** @var list<array<string, mixed>> */
    public array $secrets = [];

    public bool $ok = true;

    public function isConfigured(): bool { return true; }

    public function createInstance(array $params): array
    {
        $this->created[] = $params;

        return $this->ok ? ['ok' => true, 'external_id' => '203'] : ['ok' => false, 'error' => 'boom'];
    }

    public function getInstance(string $instanceId): array { return ['ok' => true, 'status' => 'running', 'ipv4' => '1.2.3.4']; }

    public function listImages(): array { return ['ok' => true, 'images' => []]; }

    public function createSecret(string $name, string $type, string $value): array
    {
        $this->secrets[] = ['name' => $name, 'type' => $type];

        return $this->ok ? ['ok' => true, 'secret_id' => 777] : ['ok' => false, 'error' => 'boom'];
    }
}

final class VpsProvisionerTest extends SalesFlowTestCase
{
    private function provisioner(VpsGateway $vps): VpsProvisioner
    {
        return new VpsProvisioner(new FakeOrgGateways(vps: $vps), app(VaultService::class));
    }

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
        // La Bóveda cifra con la organización en contexto; se fija como en una petición autenticada.
        app(CurrentOrganization::class)->set((string) $service->organization_id);

        return $service->refresh();
    }

    public function test_creates_instance_with_secret_and_dispatches_sync(): void
    {
        Bus::fake();
        $service = $this->vpsService();
        $vps = new FakeVpsGateway;

        $result = $this->provisioner($vps)->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('203', $result['external_id']);
        // Secreto creado en Contabo ANTES de la instancia, y su id pasado como rootPassword.
        $this->assertCount(1, $vps->secrets);
        $this->assertSame('password', $vps->secrets[0]['type']);
        $this->assertCount(1, $vps->created);
        $this->assertSame('V91', $vps->created[0]['productId']);
        $this->assertSame(777, $vps->created[0]['rootPassword']);

        $fresh = Service::query()->findOrFail($service->id);
        $this->assertSame('203', $fresh->custom['vps_instance_id']);
        $this->assertSame('provisioning', $fresh->custom['vps_status']);
        $this->assertNotEmpty($fresh->custom['vps_vault_secret_id']);

        // Copia cifrada en la Bóveda, ligada a este servicio y cliente; la contraseña no está en custom.
        $secret = Secret::query()->findOrFail($fresh->custom['vps_vault_secret_id']);
        $this->assertSame('service', $secret->owner_type);
        $this->assertSame($service->id, $secret->owner_id);
        $this->assertSame($service->customer_id, $secret->customer_id);
        $this->assertArrayNotHasKey('vps_password', (array) $fresh->custom);

        Bus::assertDispatched(SyncVpsInstance::class);
    }

    public function test_product_without_vps_spec_or_image_fails(): void
    {
        Bus::fake();
        $vps = new FakeVpsGateway;
        $noSpec = $this->vpsService(false);
        $this->assertSame('failed', $this->provisioner($vps)->provision($noSpec)['status']);
        $this->assertCount(0, $vps->created);

        $noImage = $this->vpsService(true, ['os' => '']);
        config(['hub.provisioning.vps.contabo.default_image' => '']);
        $result = $this->provisioner($vps)->provision($noImage);
        $this->assertSame('failed', $result['status']);
        $this->assertCount(0, $vps->created);
        $this->assertCount(0, $vps->secrets);

        // Si Contabo rechaza (secreto falla), no se crea instancia y el mensaje lo refleja.
        $vps->ok = false;
        $noImage->forceFill(['custom' => ['os' => 'img-1']])->save();
        $rejected = $this->provisioner($vps)->provision($noImage->refresh());
        $this->assertSame('failed', $rejected['status']);
        $this->assertStringContainsString('boom', $rejected['message']);
        $this->assertCount(0, $vps->created);
    }

    public function test_idempotent_when_instance_already_recorded(): void
    {
        Bus::fake();
        $service = $this->vpsService(true, ['os' => 'img-ubuntu', 'vps_instance_id' => '999']);
        $vps = new FakeVpsGateway;

        $result = $this->provisioner($vps)->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('999', $result['external_id']);
        $this->assertCount(0, $vps->created);
        $this->assertCount(0, $vps->secrets);
        Bus::assertNotDispatched(SyncVpsInstance::class);
    }

    public function test_router_uses_vps_only_when_driver_is_contabo(): void
    {
        Bus::fake();
        $service = $this->vpsService();
        $vps = new FakeVpsGateway;
        $router = new HostingAwareProvisioner(new ManualProvisioner, new WhmProvisioner(new FakeOrgGateways(whm: new UnconfiguredWhmConnector)), $this->provisioner($vps));

        config(['hub.provisioning.vps.driver' => 'manual']);
        $this->assertNull($router->provision($service)['connector']);
        $this->assertCount(0, $vps->created);

        config(['hub.provisioning.vps.driver' => 'contabo']);
        $this->assertSame('contabo', $router->provision($service)['connector']);
        $this->assertCount(1, $vps->created);

        $this->assertFalse((new UnconfiguredContaboConnector)->isConfigured());
    }
}
