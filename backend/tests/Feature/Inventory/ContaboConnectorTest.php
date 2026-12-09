<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Connectors\ContaboConnector;
use App\Modules\Inventory\Connectors\UnconfiguredContaboConnector;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** ContaboConnector contra la API de Contabo simulada con Http::fake (sin red). */
final class ContaboConnectorTest extends TestCase
{
    private function connector(array $over = []): ContaboConnector
    {
        return new ContaboConnector($over + [
            'client_id' => 'cid', 'client_secret' => 'csecret', 'api_user' => 'user@example.test', 'api_password' => 'apipass',
            'token_url' => 'https://auth.contabo.com/auth/realms/contabo/protocol/openid-connect/token',
            'api_url' => 'https://api.contabo.com', 'verify_tls' => true, 'timeout' => 5,
        ]);
    }

    private function params(): array
    {
        return ['productId' => 'V91', 'imageId' => 'img-1', 'region' => 'EU', 'period' => 1, 'displayName' => 'nc-test'];
    }

    public function test_create_and_get_instance_use_token_then_bearer(): void
    {
        Http::fake([
            'auth.contabo.com/*' => Http::sequence()->push(['access_token' => 'TOK123', 'expires_in' => 300]),
            'api.contabo.com/v1/compute/instances/203*' => Http::sequence()
                ->push(['data' => [['instanceId' => 203, 'status' => 'running', 'ipConfig' => ['v4' => ['ip' => '1.2.3.4']]]]]),
            'api.contabo.com/v1/compute/instances' => Http::sequence()
                ->push(['data' => [['instanceId' => 203, 'status' => 'provisioning']]], 201),
        ]);
        $connector = $this->connector();

        $created = $connector->createInstance($this->params());
        $this->assertTrue($created['ok']);
        $this->assertSame('203', $created['external_id']);

        $got = $connector->getInstance('203');
        $this->assertTrue($got['ok']);
        $this->assertSame('running', $got['status']);
        $this->assertSame('1.2.3.4', $got['ipv4']);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'auth.contabo.com') && $r['grant_type'] === 'password' && $r['username'] === 'user@example.test');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/compute/instances')
            && $r->hasHeader('Authorization', 'Bearer TOK123') && $r->hasHeader('x-request-id')
            && $r['productId'] === 'V91' && $r['imageId'] === 'img-1' && $r['period'] === 1);
        // El token se reutiliza: una sola llamada de autenticación.
        Http::assertSentCount(3);
    }

    public function test_api_rejection_and_auth_failure_return_ok_false(): void
    {
        Http::fake([
            'auth.contabo.com/*' => Http::sequence()->push(['access_token' => 'TOK'])->push('nope', 401),
            'api.contabo.com/*' => Http::response(['message' => 'bad product'], 422),
        ]);

        $rejected = $this->connector()->createInstance($this->params());
        $this->assertFalse($rejected['ok']);
        $this->assertStringContainsString('bad product', $rejected['error']);

        $auth = $this->connector()->getInstance('1');
        $this->assertFalse($auth['ok']);
        $this->assertStringNotContainsString('apipass', json_encode($auth));
    }

    public function test_create_secret_returns_id_and_hides_value(): void
    {
        Http::fake([
            'auth.contabo.com/*' => Http::sequence()->push(['access_token' => 'TOK']),
            'api.contabo.com/v1/secrets' => Http::response(['data' => [['secretId' => 555]]], 201),
        ]);

        $res = $this->connector()->createSecret('nc-vps-abc', 'password', 'S3cret-Pass-12345678');

        $this->assertTrue($res['ok']);
        $this->assertSame(555, $res['secret_id']);
        // El valor crudo nunca viaja de vuelta en la respuesta.
        $this->assertStringNotContainsString('S3cret-Pass', json_encode($res));
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/secrets')
            && $r['type'] === 'password' && $r['name'] === 'nc-vps-abc' && $r->hasHeader('Authorization', 'Bearer TOK'));
    }

    public function test_unconfigured_connectors_fail_without_network(): void
    {
        Http::fake();
        $unset = $this->connector(['api_password' => '']);
        $this->assertFalse($unset->isConfigured());
        $this->assertFalse($unset->createInstance($this->params())['ok']);
        $this->assertFalse($unset->createSecret('n', 'password', 'v')['ok']);
        $this->assertTrue($this->connector()->isConfigured());

        $null = new UnconfiguredContaboConnector;
        $this->assertFalse($null->isConfigured());
        $this->assertFalse($null->createInstance($this->params())['ok']);
        $this->assertFalse($null->getInstance('1')['ok']);
        $this->assertFalse($null->createSecret('n', 'password', 'v')['ok']);
        Http::assertNothingSent();
    }

    public function test_from_config_reads_hub_config(): void
    {
        config()->set('hub.provisioning.vps.contabo.client_id', 'a');
        config()->set('hub.provisioning.vps.contabo.client_secret', 'b');
        config()->set('hub.provisioning.vps.contabo.api_user', 'c');
        config()->set('hub.provisioning.vps.contabo.api_password', 'd');

        $this->assertTrue(ContaboConnector::fromConfig()->isConfigured());
    }
}
