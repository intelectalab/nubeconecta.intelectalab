<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Models\User;
use App\Modules\Billing\Connectors\SunatCredentialConnector;
use App\Modules\Billing\Contracts\CardGatewayConnector;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\ProviderAccount;
use App\Shared\Mail\ElasticEmailConnector;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * "Servicios externos": conectar una cuenta de proveedor (registrador) por API.
 * Las credenciales van CIFRADAS a la Bóveda (nunca se devuelven); probar y
 * sincronizar las leen como lectura de sistema (bitácora connector_use) y la
 * sincronización es solo lectura contra el registrador.
 */
final class ProviderIntegrationTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    private function registrarAccount(): array
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'NS', 'name' => 'NameSilo', 'type' => 'registrar'])->assertCreated()->json('data');

        return $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta NameSilo'])->assertCreated()->json('data');
    }

    public function test_connect_stores_credentials_in_vault_without_leaking_then_tests_and_syncs(): void
    {
        $account = $this->registrarAccount();

        // Sin credenciales todavía.
        $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")
            ->assertOk()->assertJsonPath('meta.has_credentials', false);

        // Guardar conector + credenciales.
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'namesilo',
            'connector_enabled' => true,
            'credentials' => ['key' => 'NS-SECRET-KEY'],
        ])->assertOk()->assertJsonPath('meta.has_credentials', true)->assertJsonPath('data.connector', 'namesilo');

        // Quedó en la Bóveda, cifrado y marcado como credencial de conector.
        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'registrar',
        ]);
        // El valor NUNCA se devuelve.
        $shown = $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->json();
        $this->assertStringNotContainsString('NS-SECRET-KEY', json_encode($shown));

        // Probar conexión (respuesta grabada, sin red).
        Http::fake(['sandbox.namesilo.com/api/listDomains*' => Http::response(['reply' => ['code' => 300, 'domains' => ['detail' => ['ejemplo.com']]]])]);
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/test-connection")
            ->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.count', 1);
        $this->assertNotNull(ProviderAccount::query()->find($account['id'])->last_tested_at);

        // Dominio local de la cuenta + sincronizar (solo lectura: getDomainInfo).
        $domain = Domain::query()->create(['name' => 'ejemplo.com', 'tld' => 'com', 'provider_account_id' => $account['id'], 'holder' => 'company', 'status' => 'active']);
        Http::fake(['sandbox.namesilo.com/api/getDomainInfo*' => Http::response(['reply' => ['code' => 300, 'expires' => '2027-10-01', 'locked' => 'Yes', 'nameservers' => ['nameserver' => ['ns1.a.com', 'ns2.a.com']]]])]);
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/sync")
            ->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.updated', 1);

        $domain->refresh();
        $this->assertSame('2027-10-01', $domain->registry_expires_at->format('Y-m-d'));
        $this->assertTrue((bool) $domain->lock);
        $this->assertSame('api', $domain->sync_mode);
        $this->assertNotNull($domain->last_synced_at);

        // Bitácora: uso por conector (sin persona en el flujo de reveal).
        $this->assertDatabaseHas('secret_access_logs', ['action' => 'connector_use']);
    }

    public function test_hosting_account_connects_whm_and_tests_connection(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'WHM', 'name' => 'cPanel/WHM', 'type' => 'hosting'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Servidor principal'])->assertCreated()->json('data');

        // El catálogo ofrece el conector whm para un proveedor de hosting.
        $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")
            ->assertOk()->assertJsonPath('meta.supported.whm', ['host', 'username', 'token']);

        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'whm',
            'connector_enabled' => true,
            'credentials' => ['host' => 'whm.example.com', 'username' => 'root', 'token' => 'WHM-TOKEN-XYZ'],
        ])->assertOk()->assertJsonPath('data.connector', 'whm');

        // Credencial en la Bóveda con kind 'whm', sin filtrar el token.
        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'whm',
        ]);
        $shown = $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->json();
        $this->assertStringNotContainsString('WHM-TOKEN-XYZ', json_encode($shown));

        // Probar conexión (solo lectura: WHM listaccts).
        Http::fake(['whm.example.com:2087/*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['acct' => [['user' => 'cli1'], ['user' => 'cli2']]]])]);
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/test-connection")
            ->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.count', 2);
    }

    public function test_cloud_account_connects_contabo_and_tests_connection(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'CTB', 'name' => 'Contabo', 'type' => 'cloud'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta Contabo'])->assertCreated()->json('data');

        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'contabo',
            'connector_enabled' => true,
            'credentials' => ['client_id' => 'cid', 'client_secret' => 'csecret', 'api_user' => 'u@x.com', 'api_password' => 'CTB-PASS'],
        ])->assertOk()->assertJsonPath('data.connector', 'contabo');

        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'cloud',
        ]);
        $shown = $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->json();
        $this->assertStringNotContainsString('CTB-PASS', json_encode($shown));

        // Probar conexión (solo lectura: autenticar + listar instancias).
        Http::fake([
            '*openid-connect/token' => Http::response(['access_token' => 'TOKEN-123']),
            'api.contabo.com/v1/compute/instances*' => Http::response(['data' => [['instanceId' => 1]]]),
        ]);
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/test-connection")
            ->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.count', 1);
    }

    public function test_payment_account_connects_mercadopago_and_tests_connection(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'MP', 'name' => 'Mercado Pago', 'type' => 'payment'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Mercado Pago'])->assertCreated()->json('data');

        // El catálogo ofrece el conector mercadopago para un proveedor de pagos.
        $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")
            ->assertOk()->assertJsonPath('meta.supported.mercadopago', ['access_token', 'webhook_secret']);

        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'mercadopago',
            'connector_enabled' => true,
            'credentials' => ['access_token' => 'MP-ACCESS-TOKEN', 'webhook_secret' => 'MP-WH-SECRET'],
        ])->assertOk()->assertJsonPath('data.connector', 'mercadopago');

        // Credencial en la Bóveda (kind api_token), sin filtrar el token.
        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'api_token',
        ]);
        $shown = $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->json();
        $this->assertStringNotContainsString('MP-ACCESS-TOKEN', json_encode($shown));

        // Probar conexión (solo lectura: GET /users/me).
        Http::fake(['api.mercadopago.com/users/me' => Http::response(['id' => 123456, 'nickname' => 'TESTUSER'])]);
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/test-connection")
            ->assertOk()->assertJsonPath('data.ok', true);
    }

    public function test_payment_gateway_uses_vault_credentials_when_present_else_env(): void
    {
        config([
            'hub.billing.card_gateway.mercadopago.access_token' => 'ENV-TOKEN',
            'hub.billing.card_gateway.mercadopago.webhook_secret' => 'ENV-WH',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
        ]);
        Http::fake(['api.mercadopago.com/*' => Http::response(['id' => 123, 'status' => 'approved', 'transaction_amount' => 10, 'currency_id' => 'PEN'])]);

        // Sin cuenta de pago en la Bóveda: el cobro usa el token del .env.
        app(CardGatewayConnector::class)->getTransaction('123');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer ENV-TOKEN'));

        // Con credenciales cargadas en "Servicios externos" (Bóveda): el cobro usa ese token.
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'MP', 'name' => 'Mercado Pago', 'type' => 'payment'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Mercado Pago'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'mercadopago', 'connector_enabled' => true,
            'credentials' => ['access_token' => 'VAULT-TOKEN', 'webhook_secret' => 'VAULT-WH'],
        ])->assertOk();

        app(CardGatewayConnector::class)->getTransaction('123');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer VAULT-TOKEN'));
    }

    public function test_email_account_connects_elastic_email_and_overrides_smtp_from_vault(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'EE', 'name' => 'Elastic Email', 'type' => 'email'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Elastic Email'])->assertCreated()->json('data');

        // El catálogo ofrece el conector elastic_email para un proveedor de correo.
        $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")
            ->assertOk()->assertJsonPath('meta.supported.elastic_email', ['username', 'password']);

        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'elastic_email', 'connector_enabled' => true,
            'credentials' => ['username' => 'smtp-user@nube', 'password' => 'SMTP-SECRET'],
        ])->assertOk()->assertJsonPath('data.connector', 'elastic_email');

        // Credencial en la Bóveda, sin filtrar la clave.
        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'api_token',
        ]);
        $shown = $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->json();
        $this->assertStringNotContainsString('SMTP-SECRET', json_encode($shown));

        // Al resolver el gestor de correo (envío), la Bóveda sustituye al .env.
        config(['mail.mailers.smtp.username' => 'ENV-USER', 'mail.mailers.smtp.password' => 'ENV-PASS']);
        $this->app->forgetInstance('mail.manager');
        $this->app->make('mail.manager');
        $this->assertSame('smtp-user@nube', config('mail.mailers.smtp.username'));
        $this->assertSame('SMTP-SECRET', config('mail.mailers.smtp.password'));
    }

    public function test_email_connector_reports_missing_credentials_without_network(): void
    {
        // Sin host/usuario/clave: falla limpio, sin abrir ninguna conexión.
        $this->assertFalse((new ElasticEmailConnector([]))->testConnection()['ok']);
    }

    public function test_einvoice_account_stores_sunat_credentials_and_validates_format(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'SUNAT', 'name' => 'SUNAT', 'type' => 'einvoice'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'SUNAT (SOL)'])->assertCreated()->json('data');

        // El catálogo ofrece el conector sunat para un proveedor de facturación electrónica.
        $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")
            ->assertOk()->assertJsonPath('meta.supported.sunat', ['ruc', 'sol_user', 'sol_password']);

        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'sunat', 'connector_enabled' => true,
            'credentials' => ['ruc' => '20100070970', 'sol_user' => 'MODDATOS', 'sol_password' => 'SOL-SECRET'],
        ])->assertOk()->assertJsonPath('data.connector', 'sunat');

        // Credencial en la Bóveda (kind app_admin), sin filtrar la clave SOL.
        $this->assertDatabaseHas('secrets', [
            'owner_type' => 'provider_account', 'owner_id' => $account['id'],
            'is_connector_credential' => true, 'kind' => 'app_admin',
        ]);
        $shown = $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->json();
        $this->assertStringNotContainsString('SOL-SECRET', json_encode($shown));

        // Prueba: valida el formato (no emite ni contacta a SUNAT).
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/test-connection")
            ->assertOk()->assertJsonPath('data.ok', true);
    }

    public function test_sunat_connector_rejects_bad_ruc(): void
    {
        $r = (new SunatCredentialConnector(['ruc' => '123', 'sol_user' => 'u', 'sol_password' => 'p']))->testConnection();
        $this->assertFalse($r['ok']);
    }

    public function test_connector_must_match_provider_type(): void
    {
        $account = $this->registrarAccount();
        // whm no aplica a un proveedor registrador.
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'whm',
            'credentials' => ['host' => 'h', 'username' => 'u', 'token' => 't'],
        ])->assertUnprocessable();
    }

    public function test_credentials_require_all_connector_fields(): void
    {
        $account = $this->registrarAccount();
        // namecheap exige cuatro llaves; falta client_ip.
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'namecheap',
            'credentials' => ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u'],
        ])->assertUnprocessable();
    }

    public function test_integration_requires_permission(): void
    {
        $account = $this->registrarAccount();
        $this->actingAs($this->makeUser([], mfa: true));
        $this->getJson("/api/v1/admin/provider-accounts/{$account['id']}/integration")->assertForbidden();
        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/sync")->assertForbidden();
    }
}
