<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Models\User;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Comando de consola "hub:integraciones:conectar": conecta una cuenta de
 * proveedor pidiendo las credenciales con entrada oculta, las guarda cifradas en
 * la Bóveda y prueba la conexión. Aquí se simulan los prompts (sin secretos reales).
 */
final class ConnectIntegrationCommandTest extends IdentityTestCase
{
    private function hostingAccount(): array
    {
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($admin);
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'WHM', 'name' => 'cPanel/WHM', 'type' => 'hosting'])->assertCreated()->json('data');

        return $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Servidor principal'])->assertCreated()->json('data');
    }

    public function test_command_stores_credentials_in_vault_hidden(): void
    {
        $account = $this->hostingAccount();

        $this->artisan('hub:integraciones:conectar', ['--account' => $account['id'], '--connector' => 'whm', '--no-test' => true])
            ->expectsQuestion('  host', 'whm.example.com')
            ->expectsQuestion('  username', 'root')
            ->expectsQuestion('  token', 'WHM-TOKEN-XYZ')
            ->assertExitCode(0);

        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'whm',
        ]);
        $this->assertSame('whm', ProviderAccount::query()->find($account['id'])->connector);
    }

    public function test_command_tests_connection_after_connecting(): void
    {
        $account = $this->hostingAccount();
        Http::fake(['whm.example.com:2087/*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['acct' => [['user' => 'cli1']]]])]);

        $this->artisan('hub:integraciones:conectar', ['--account' => $account['id'], '--connector' => 'whm'])
            ->expectsQuestion('  host', 'whm.example.com')
            ->expectsQuestion('  username', 'root')
            ->expectsQuestion('  token', 'WHM-TOKEN-XYZ')
            ->assertExitCode(0);

        $this->assertNotNull(ProviderAccount::query()->find($account['id'])->last_tested_at);
    }
}
