<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Models\User;
use App\Modules\Billing\Services\CardGatewayResolver;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/** Historia 554: conexión guiada de Mercado Pago en un solo paso, validada contra MP, con credenciales en la Bóveda. */
final class CardGatewayOnboardingTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
        DB::table('organizations')->where('id', $this->org)->update(['is_operator' => false]);
    }

    private function fakeMp(bool $ok): void
    {
        Http::fake(['*users/me*' => Http::response($ok ? ['id' => 123, 'site_id' => 'MPE'] : ['message' => 'invalid'], $ok ? 200 : 401)]);
    }

    public function test_status_is_disconnected_before_connecting(): void
    {
        $this->getJson('/api/v1/admin/providers/card-gateway')->assertOk()
            ->assertJsonPath('data.connected', false)
            ->assertJsonPath('data.sandbox', true);
    }

    public function test_guided_connect_stores_credentials_tests_and_enables_the_gateway(): void
    {
        $this->fakeMp(true);

        $res = $this->postJson('/api/v1/admin/providers/card-gateway/connect', [
            'access_token' => 'TENANT-TOKEN', 'webhook_secret' => 'TENANT-SECRET',
        ])->assertOk();
        $res->assertJsonPath('data.connected', true)->assertJsonPath('data.test.ok', true);

        $accountId = (string) $res->json('data.account_id');
        $this->assertTrue((bool) DB::table('provider_accounts')->where('id', $accountId)->value('connector_enabled'));
        // Credenciales en la Bóveda, no en la respuesta.
        $this->assertTrue(app(VaultService::class)->hasConnectorCredentials('provider_account', $accountId));
        $res->assertJsonMissingPath('data.test.access_token');
        // Auditoría sin credenciales.
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'card_gateway.connected')->exists());

        // De punta a punta: la pasarela de la organización queda configurada.
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(CardGatewayResolver::class)->forOrganization($this->org)->isConfigured());

        // El estado ahora reporta conectado.
        $this->getJson('/api/v1/admin/providers/card-gateway')->assertOk()->assertJsonPath('data.connected', true);
    }

    public function test_invalid_credentials_do_not_enable_the_gateway(): void
    {
        $this->fakeMp(false);

        $this->postJson('/api/v1/admin/providers/card-gateway/connect', [
            'access_token' => 'BAD', 'webhook_secret' => 'SECRET',
        ])->assertOk()->assertJsonPath('data.connected', false)->assertJsonPath('data.test.ok', false);

        // No se habilita: el resolver no toma una cuenta deshabilitada (no se cobra con credenciales sin validar).
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(CardGatewayResolver::class)->forOrganization($this->org)->isConfigured());
    }

    public function test_connect_requires_update_permission(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser([]));
        $this->postJson('/api/v1/admin/providers/card-gateway/connect', [
            'access_token' => 'X', 'webhook_secret' => 'Y',
        ])->assertStatus(403);
    }

    public function test_connect_validates_required_fields(): void
    {
        $this->postJson('/api/v1/admin/providers/card-gateway/connect', ['access_token' => ''])->assertStatus(422);
    }
}
