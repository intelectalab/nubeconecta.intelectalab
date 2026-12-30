<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Services\Jobs\SyncVpsInstance;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Support\VpsProvisioner;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;

/** Gateway configurable para el job de sondeo: controla qué devuelve getInstance. */
final class SyncStubVpsGateway implements VpsGateway
{
    /** @var array<string, mixed> */
    public array $instanceResult = ['ok' => true, 'status' => 'running', 'ipv4' => '5.6.7.8'];

    public int $getCalls = 0;

    public function isConfigured(): bool { return true; }

    public function createInstance(array $params): array { return ['ok' => true, 'external_id' => '555']; }

    public function getInstance(string $instanceId): array
    {
        $this->getCalls++;

        return $this->instanceResult;
    }

    public function createSecret(string $name, string $type, string $value): array { return ['ok' => true, 'secret_id' => 42]; }

    public function listImages(): array { return ['ok' => true, 'images' => []]; }
}

final class SyncVpsInstanceTest extends SalesFlowTestCase
{
    /** Aprovisiona un servicio VPS (crea el secreto en la Bóveda, deja vps_status=provisioning). */
    private function provisionedVpsService(): Service
    {
        $org = (string) DB::table('products')->where('id', $this->hostingProduct)->value('organization_id');
        $provider = (string) Str::uuid();
        DB::table('providers')->insert(['id' => $provider, 'organization_id' => $org, 'code' => 'contabo-s', 'name' => 'Contabo', 'type' => 'hosting']);
        $this->putJson("/api/v1/admin/products/{$this->hostingProduct}/vps-spec", [
            'vcpu' => 2, 'ram_mb' => 4096, 'disk_gb' => 100, 'provider_id' => $provider, 'provider_plan_ref' => 'V91',
        ])->assertSuccessful();

        $this->approvedOrder(null, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('product_id', $this->hostingProduct)->firstOrFail();
        $service->forceFill(['custom' => array_merge((array) $service->custom, ['os' => 'img-ubuntu'])])->save();
        app(CurrentOrganization::class)->set((string) $service->organization_id);

        Bus::fake();
        (new VpsProvisioner(new FakeOrgGateways(vps: new SyncStubVpsGateway), app(VaultService::class)))->provision($service);
        Bus::assertDispatched(SyncVpsInstance::class);

        return $service->refresh();
    }

    private function runSync(Service $service, VpsGateway $vps): void
    {
        (new SyncVpsInstance((string) $service->organization_id, (string) $service->id))
            ->handle(new FakeOrgGateways(vps: $vps), app(VaultService::class), app(CurrentOrganization::class), app(NotificationService::class));
    }

    public function test_marks_ready_sets_host_and_sends_welcome_when_running(): void
    {
        $service = $this->provisionedVpsService();
        // Contacto con correo para el cliente del servicio (destinatario de la bienvenida).
        $this->portalUser((string) $service->customer_id, 'vps.cliente@ex.test');

        $this->assertSame('provisioning', $service->custom['vps_status']);
        $vaultSecretId = (string) $service->custom['vps_vault_secret_id'];

        $vps = new SyncStubVpsGateway;
        $vps->instanceResult = ['ok' => true, 'status' => 'running', 'ipv4' => '5.6.7.8'];
        $this->runSync($service, $vps);

        $fresh = Service::query()->findOrFail($service->id);
        $this->assertSame('ready', $fresh->custom['vps_status']);
        $this->assertSame('5.6.7.8', $fresh->custom['vps_ip']);
        $this->assertArrayHasKey('access', $fresh->custom);
        // La contraseña nunca se guarda en custom.
        $this->assertArrayNotHasKey('vps_password', (array) $fresh->custom);

        // El secreto de la Bóveda recibió la IP como host.
        $this->assertSame('5.6.7.8', (string) DB::table('secrets')->where('id', $vaultSecretId)->value('host'));

        // Correo de bienvenida encolado al contacto del cliente.
        $delivery = DB::table('notification_deliveries')
            ->where('entity_type', 'service')->where('entity_id', $service->id)
            ->where('event', 'service.access_ready')->first();
        $this->assertNotNull($delivery);
        $this->assertSame('vps.cliente@ex.test', $delivery->recipient_address);
    }

    public function test_retries_while_still_provisioning(): void
    {
        $service = $this->provisionedVpsService();

        Bus::fake();
        $vps = new SyncStubVpsGateway;
        $vps->instanceResult = ['ok' => true, 'status' => 'provisioning'];
        $this->runSync($service, $vps);

        $fresh = Service::query()->findOrFail($service->id);
        $this->assertSame('provisioning', $fresh->custom['vps_status']);
        $this->assertSame(1, $fresh->custom['vps_sync_attempts']);
        Bus::assertDispatched(SyncVpsInstance::class);
    }

    public function test_marks_timeout_after_max_attempts(): void
    {
        $service = $this->provisionedVpsService();
        // Un intento antes del máximo (20): el siguiente sondeo sin IP debe marcar timeout.
        $service->forceFill(['custom' => array_merge((array) $service->custom, ['vps_sync_attempts' => 19])])->save();

        Bus::fake();
        $vps = new SyncStubVpsGateway;
        $vps->instanceResult = ['ok' => true, 'status' => 'provisioning'];
        $this->runSync($service->refresh(), $vps);

        $fresh = Service::query()->findOrFail($service->id);
        $this->assertSame('provision_timeout', $fresh->custom['vps_status']);
        Bus::assertNotDispatched(SyncVpsInstance::class);
    }

    public function test_noop_when_already_ready(): void
    {
        $service = $this->provisionedVpsService();
        $service->forceFill(['custom' => array_merge((array) $service->custom, ['vps_status' => 'ready'])])->save();

        $vps = new SyncStubVpsGateway;
        $this->runSync($service->refresh(), $vps);

        // No vuelve a consultar la instancia si ya está listo.
        $this->assertSame(0, $vps->getCalls);
    }
}
