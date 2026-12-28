<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Connectors\DigitalOceanConnector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Conector DigitalOcean v2 (historia 523): capacidades según configuración,
 * adaptación de droplets a la forma del sincronizador, creación con cloud-init,
 * consulta de estado y fallo cerrado (nunca lanza, nunca inventa éxito). Solo
 * con Http::fake: no toca la API real.
 */
final class DigitalOceanConnectorTest extends TestCase
{
    private function connector(array $over = []): DigitalOceanConnector
    {
        return new DigitalOceanConnector(array_merge(
            ['api_url' => 'https://api.digitalocean.test', 'token' => 'dop_v1_tok', 'verify_tls' => false, 'timeout' => 5],
            $over,
        ));
    }

    public function test_capabilities_require_a_token(): void
    {
        $this->assertSame([], (new DigitalOceanConnector([]))->capabilities());
        $this->assertSame(['create', 'status', 'list_instances'], $this->connector()->capabilities());
    }

    public function test_list_instances_maps_droplets_to_the_common_shape(): void
    {
        Http::fake(['api.digitalocean.test/v2/droplets*' => Http::response([
            'droplets' => [
                [
                    'id' => 111, 'name' => 'web-1', 'status' => 'active', 'size_slug' => 's-1vcpu-1gb',
                    'vcpus' => 1, 'memory' => 1024, 'disk' => 25,
                    'region' => ['slug' => 'nyc3'], 'image' => ['distribution' => 'Ubuntu', 'name' => '22.04 x64'],
                    'networks' => ['v4' => [['type' => 'private', 'ip_address' => '10.0.0.2'], ['type' => 'public', 'ip_address' => '203.0.113.9']]],
                ],
                ['id' => 222, 'name' => 'apagado', 'status' => 'off', 'size_slug' => 's-2vcpu-2gb', 'vcpus' => 2, 'memory' => 2048, 'disk' => 50, 'region' => ['slug' => 'ams3']],
            ],
            'links' => [], 'meta' => ['total' => 2],
        ])]);

        $r = $this->connector()->listInstances();

        $this->assertTrue($r['ok']);
        $this->assertCount(2, $r['instances']);
        $first = $r['instances'][0];
        $this->assertSame('111', $first['instanceId']);
        $this->assertSame('web-1', $first['displayName']);
        $this->assertSame('active', $first['status']);
        $this->assertSame('nyc3', $first['region']);
        $this->assertSame('s-1vcpu-1gb', $first['productId']);
        $this->assertSame(1, $first['cpuCores']);
        $this->assertSame(1024, $first['ramMb']);
        $this->assertSame(25 * 1024, $first['diskMb']); // GB → MB
        $this->assertSame('203.0.113.9', $first['ipConfig']['v4']['ip']); // IPv4 pública, no la privada
        $this->assertSame('stopped', $r['instances'][1]['status']); // off → stopped
    }

    public function test_create_droplet_sends_cloud_init_and_returns_id(): void
    {
        Http::fake(['api.digitalocean.test/v2/droplets' => Http::response(['droplet' => ['id' => 987]], 202)]);

        $r = $this->connector()->createDroplet([
            'name' => 'nc-abc', 'region' => 'nyc3', 'size' => 's-1vcpu-1gb', 'image' => 'ubuntu-22-04-x64',
            'user_data' => "#cloud-config\nchpasswd:\n  list: |\n    root:secreta\n",
        ]);

        $this->assertTrue($r['ok']);
        $this->assertSame('987', $r['external_id']);
        Http::assertSent(function ($req) {
            $body = $req->data();

            return $req->method() === 'POST'
                && str_contains((string) ($body['user_data'] ?? ''), 'cloud-config')
                && ($body['size'] ?? '') === 's-1vcpu-1gb';
        });
    }

    public function test_get_droplet_returns_status_and_public_ip(): void
    {
        Http::fake(['api.digitalocean.test/v2/droplets/987' => Http::response([
            'droplet' => ['id' => 987, 'status' => 'active', 'networks' => ['v4' => [['type' => 'public', 'ip_address' => '198.51.100.7']]]],
        ])]);

        $r = $this->connector()->getDroplet('987');

        $this->assertTrue($r['ok']);
        $this->assertSame('active', $r['status']);
        $this->assertSame('198.51.100.7', $r['ipv4']);
    }

    public function test_fails_closed_when_unconfigured_unreachable_or_rejected(): void
    {
        $this->assertFalse((new DigitalOceanConnector([]))->listInstances()['ok']);
        $this->assertFalse((new DigitalOceanConnector([]))->createDroplet(['name' => 'x'])['ok']);

        Http::fake(fn () => throw new ConnectionException('red caída'));
        $this->assertFalse($this->connector()->listInstances()['ok']);

        Http::fake(['api.digitalocean.test/*' => Http::response(['id' => 'unauthorized', 'message' => 'Unable to authenticate'], 401)]);
        $this->assertFalse($this->connector()->testConnection()['ok']);
        $this->assertFalse($this->connector()->createDroplet(['name' => 'x', 'region' => 'nyc3', 'size' => 's', 'image' => 'i'])['ok']);
    }

    public function test_test_connection_reports_total_count(): void
    {
        Http::fake(['api.digitalocean.test/v2/droplets*' => Http::response(['droplets' => [], 'meta' => ['total' => 7]])]);

        $r = $this->connector()->testConnection();

        $this->assertTrue($r['ok']);
        $this->assertSame(7, $r['count']);
        $this->assertContains('list_instances', $r['capabilities']);
    }
}
