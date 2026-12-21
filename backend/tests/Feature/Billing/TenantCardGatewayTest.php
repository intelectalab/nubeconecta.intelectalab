<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Billing\Services\CardGatewayResolver;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Mercado Pago POR INQUILINO (D-46 2/2): el checkout del inquilino cobra a SU cuenta
 * (credenciales de su Bóveda) y el notification_url lleva su id de cuenta para que el
 * webhook enrute de vuelta y verifique la firma con SU clave. Un inquilino sin cuenta
 * propia queda sin pasarela (no se cobra por la del operador).
 */
final class TenantCardGatewayTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const TENANT_SECRET = 'TENANT-WEBHOOK-SECRET';

    private User $admin;

    private string $org;

    private string $accountId;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://api.hub.test',
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.portal_url' => 'https://portal.hub.test',
            'hub.billing.card_gateway.mercadopago.access_token' => 'CONFIG-TOKEN',
            'hub.billing.card_gateway.mercadopago.webhook_secret' => 'CONFIG-SECRET',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        Http::fake([
            '*/checkout/preferences' => Http::response(['id' => 'pref-1', 'init_point' => 'https://www.mp/x', 'sandbox_init_point' => 'https://sandbox.mp/x'], 201),
            '*' => Http::response([], 200),
        ]);

        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
        // La organización en contexto hace de INQUILINO (no operadora).
        DB::table('organizations')->where('id', $this->org)->update(['is_operator' => false]);

        // Cuenta de Mercado Pago propia del inquilino, con sus credenciales en la Bóveda.
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'MP', 'name' => 'Mercado Pago', 'type' => 'payment'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'MP del inquilino'])->assertCreated()->json('data');
        $this->accountId = $account['id'];
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'mercadopago', 'connector_enabled' => true,
            'credentials' => ['access_token' => 'TENANT-ACCESS-TOKEN', 'webhook_secret' => self::TENANT_SECRET],
        ])->assertOk();
    }

    public function test_tenant_checkout_uses_its_own_account_and_routes_the_webhook(): void
    {
        $connector = app(CardGatewayResolver::class)->forOrganization($this->org);
        $this->assertTrue($connector->isConfigured());

        $connector->createCheckout('chk-1', ['inv-1'], 1000, 'PEN', 'idem-1', [
            'title' => 'Prueba', 'return_url' => 'https://ok.test/gracias', 'expires_at' => now()->addHour(),
        ]);

        // La preferencia se crea con el TOKEN del inquilino y el notification_url enruta a SU cuenta.
        Http::assertSent(function (HttpRequest $r): bool {
            if (! str_ends_with($r->url(), '/checkout/preferences')) {
                return false;
            }
            $notify = (string) ($r->data()['notification_url'] ?? '');

            return $r->hasHeader('Authorization', 'Bearer TENANT-ACCESS-TOKEN')
                && str_contains($notify, 'mp_account='.$this->accountId);
        });
    }

    public function test_tenant_without_account_has_no_gateway(): void
    {
        $otherOrg = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $otherOrg, 'name' => 'Inquilino sin MP', 'slug' => 'inq-sin-mp']);

        // Sin cuenta propia NO se cae a la del operador: el conector queda sin configurar.
        $this->assertFalse(app(CardGatewayResolver::class)->forOrganization($otherOrg)->isConfigured());
    }

    public function test_webhook_with_account_param_verifies_with_tenant_secret_and_records_in_its_org(): void
    {
        $res = $this->postWebhook(self::TENANT_SECRET, $this->accountId);
        $res->assertOk()->assertJsonPath('status', 'ignored');

        $this->assertDatabaseHas('webhook_events', ['provider' => 'card_gateway', 'organization_id' => $this->org]);
    }

    public function test_webhook_rejects_a_signature_made_with_the_wrong_secret(): void
    {
        // Enruta a la cuenta del inquilino pero firma con una clave distinta: la firma no valida.
        $this->postWebhook('OTRA-CLAVE', $this->accountId)->assertStatus(401);
    }

    private function postWebhook(string $secret, string $accountId): \Illuminate\Testing\TestResponse
    {
        $this->flushHeaders();
        $dataId = 'abc123'; // alfanumérico: el webhook registra el evento y responde "ignored" sin consultar a MP
        $ts = (int) (microtime(true) * 1000);
        $rid = 'req-'.$dataId.'-'.$ts;
        $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$rid};ts:{$ts};", $secret);

        return $this->postJson(
            "/api/v1/webhooks/mercadopago?data.id={$dataId}&type=payment&mp_account={$accountId}",
            ['id' => 'evt-'.$ts, 'type' => 'payment', 'data' => ['id' => $dataId]],
            ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $rid],
        );
    }
}
