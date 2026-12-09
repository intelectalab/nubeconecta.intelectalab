<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Connectors\UnconfiguredWhmConnector;
use App\Modules\Inventory\Connectors\WhmConnector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** WhmConnector contra WHM API 1 simulada con Http::fake (sin red). */
final class WhmConnectorTest extends TestCase
{
    private function connector(array $over = []): WhmConnector
    {
        return new WhmConnector($over + ['host' => 'whm.example.test', 'username' => 'root', 'token' => 'SECRET-TOKEN', 'verify_tls' => true, 'timeout' => 5]);
    }

    public function test_create_account_sends_whm_auth_header_and_parses_success(): void
    {
        Http::fake(['https://whm.example.test:2087/json-api/createacct*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'Account Creation Ok'], 'data' => ['acct' => []]])]);

        $result = $this->connector()->createAccount(['plan' => 'basic', 'domain' => 'cliente.example.test', 'username' => 'cliente', 'password' => 'Abc123!xyz', 'contactemail' => 'a@b.test']);

        $this->assertTrue($result['ok']);
        $this->assertSame('cliente', $result['external_id']);
        Http::assertSent(function (Request $r) {
            return $r->hasHeader('Authorization', 'whm root:SECRET-TOKEN')
                && str_contains($r->url(), '/json-api/createacct')
                && str_contains($r->url(), 'api.version=1') && str_contains($r->url(), 'username=cliente') && str_contains($r->url(), 'plan=basic');
        });
    }

    public function test_whm_error_reason_is_returned_without_leaking_the_token(): void
    {
        Http::fake(['*' => Http::response(['metadata' => ['result' => 0, 'reason' => 'Sorry, a system account already exists.']])]);

        $result = $this->connector()->createAccount(['plan' => 'basic', 'domain' => 'x.example.test', 'username' => 'x', 'password' => 'p']);

        $this->assertFalse($result['ok']);
        $this->assertSame('Sorry, a system account already exists.', $result['error']);
        $this->assertStringNotContainsString('SECRET-TOKEN', json_encode($result));
    }

    public function test_network_error_returns_ok_false_instead_of_throwing(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28 timeout'));

        $result = $this->connector()->suspendAccount('cliente');

        $this->assertSame(['ok' => false, 'error' => 'whm_unreachable'], $result);
    }

    public function test_http_failure_and_missing_config(): void
    {
        Http::fake(['*' => Http::response('forbidden', 403)]);
        $this->assertSame('whm_http_403', $this->connector()->terminateAccount('cliente')['error']);

        $unset = $this->connector(['token' => '']);
        $this->assertFalse($unset->isConfigured());
        $this->assertSame('whm_not_configured', $unset->unsuspendAccount('cliente')['error']);
        $this->assertSame('whm_not_configured', (new UnconfiguredWhmConnector)->createAccount([])['error']);
        $this->assertNull((new UnconfiguredWhmConnector)->accountSummary('cliente'));
    }

    public function test_account_summary_returns_first_account_or_null(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['metadata' => ['result' => 1], 'data' => ['acct' => [['user' => 'cliente', 'suspended' => 0]]]])
            ->push(['metadata' => ['result' => 0, 'reason' => 'no such user']])]);
        $this->assertSame('cliente', $this->connector()->accountSummary('cliente')['user']);

        $this->assertNull($this->connector()->accountSummary('nadie'));
    }
}
