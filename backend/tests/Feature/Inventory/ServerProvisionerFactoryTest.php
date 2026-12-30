<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Connectors\AwsEc2Connector;
use App\Modules\Inventory\Connectors\AwsEc2ServerProvisioner;
use App\Modules\Inventory\Connectors\ContaboServerProvisioner;
use App\Modules\Inventory\Connectors\DigitalOceanConnector;
use App\Modules\Inventory\Connectors\DigitalOceanServerProvisioner;
use App\Modules\Inventory\Connectors\ManualServerProvisioner;
use App\Modules\Inventory\Contracts\ServerProvisioner;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Data\CreateServer;
use App\Modules\Inventory\Services\ServerProvisionerFactory;
use PHPUnit\Framework\TestCase;

/** Pasarela simulada: no toca ningún proveedor real. */
final class SimulatedVpsGateway implements VpsGateway
{
    /** @var list<string> */
    public array $calls = [];

    public function isConfigured(): bool { return true; }

    public function createInstance(array $params): array { $this->calls[] = 'instance'; return ['ok' => true, 'external_id' => '99']; }

    public function getInstance(string $instanceId): array { return ['ok' => true, 'status' => 'running', 'ipv4' => '10.0.0.1']; }

    public function listImages(): array { return ['ok' => true, 'images' => []]; }

    public function createSecret(string $name, string $type, string $value): array { $this->calls[] = 'secret'; return ['ok' => true, 'secret_id' => 5]; }
}

final class ServerProvisionerFactoryTest extends TestCase
{
    public function test_selects_connector_by_provider_connector_code(): void
    {
        $factory = new ServerProvisionerFactory(new SimulatedVpsGateway);

        $this->assertInstanceOf(ContaboServerProvisioner::class, $factory->make('contabo'));
        $this->assertInstanceOf(ContaboServerProvisioner::class, $factory->make(' Contabo '));
        $this->assertInstanceOf(ManualServerProvisioner::class, $factory->make(null));
        $this->assertInstanceOf(ManualServerProvisioner::class, $factory->make('unknown_cloud'));

        // DigitalOcean: con el conector inyectado da su provisioner; sin él, cae a manual
        // (una org sin cuenta DO nunca llama a un proveedor real).
        $this->assertInstanceOf(ManualServerProvisioner::class, $factory->make('digitalocean'));
        $withDo = new ServerProvisionerFactory(new SimulatedVpsGateway, new DigitalOceanConnector(['token' => 't']));
        $this->assertInstanceOf(DigitalOceanServerProvisioner::class, $withDo->make('digitalocean'));

        // AWS EC2: igual, con el conector inyectado da su provisioner; sin él, manual.
        $this->assertInstanceOf(ManualServerProvisioner::class, $factory->make('aws'));
        $withAws = new ServerProvisionerFactory(new SimulatedVpsGateway, null, new AwsEc2Connector(['access_key_id' => 'a', 'secret_access_key' => 'b', 'region' => 'us-east-1']));
        $this->assertInstanceOf(AwsEc2ServerProvisioner::class, $withAws->make('aws'));
    }

    public function test_capabilities_drive_degradation(): void
    {
        $factory = new ServerProvisionerFactory(new SimulatedVpsGateway);

        $this->assertTrue($factory->supports('contabo', ServerProvisioner::CAP_CREATE));
        $this->assertFalse($factory->supports(null, ServerProvisioner::CAP_CREATE));
        $this->assertFalse($factory->supports('hetzner', ServerProvisioner::CAP_CREATE));
    }

    public function test_contabo_connector_wraps_gateway_secret_then_instance(): void
    {
        $gw = new SimulatedVpsGateway;
        $result = (new ServerProvisionerFactory($gw))->make('contabo')->createServer(
            new CreateServer('V91', 'img', 'EU', 1, 'nc-abc', 'nc-vps-abc', 'root', 'pw'),
            'k1',
        );

        $this->assertTrue($result->ok);
        $this->assertSame('99', $result->externalId);
        $this->assertSame(5, $result->meta['contabo_secret_id']);
        $this->assertSame(['secret', 'instance'], $gw->calls);
    }

    public function test_manual_connector_never_calls_a_provider(): void
    {
        $gw = new SimulatedVpsGateway;
        $result = (new ServerProvisionerFactory($gw))->make(null)->createServer(
            new CreateServer('V91', 'img', 'EU', 1, 'h', 's', 'root', 'pw'),
            'k1',
        );

        $this->assertFalse($result->ok);
        $this->assertSame([], $gw->calls);
    }
}
