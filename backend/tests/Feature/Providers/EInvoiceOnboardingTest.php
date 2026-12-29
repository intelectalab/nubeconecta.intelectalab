<?php

declare(strict_types=1);

namespace Tests\Feature\Providers;

use App\Models\User;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/** Historia 556: conexión guiada de facturación electrónica (Nubefact recomendado) en un paso. */
final class EInvoiceOnboardingTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const RUC = '20000000001';

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetScopedInstances();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) app(CurrentOrganization::class)->id();
    }

    private function registerRuc(string $ruc): void
    {
        if (! DB::table('legal_entities')->where('organization_id', $this->org)->where('tax_id', $ruc)->exists()) {
            $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SAC', 'tax_id' => $ruc])->assertCreated();
        }
    }

    private function creds(string $ruc): array
    {
        return ['connector' => 'nubefact', 'credentials' => ['ruc' => $ruc, 'route_url' => 'https://api.nubefact.com/api/v1/abc', 'token' => 'TENANT-TOKEN']];
    }

    public function test_status_is_disconnected_before_connecting(): void
    {
        $this->getJson('/api/v1/admin/providers/einvoice')->assertOk()
            ->assertJsonPath('data.connected', false);
    }

    public function test_guided_connect_stores_credentials_tests_and_enables(): void
    {
        $this->registerRuc(self::RUC);
        Http::fake(['*' => Http::response([], 200)]); // Nubefact responde sin errores → conexión válida.

        $res = $this->postJson('/api/v1/admin/providers/einvoice/connect', $this->creds(self::RUC))->assertOk();
        $res->assertJsonPath('data.connected', true)->assertJsonPath('data.test.ok', true);

        $accountId = (string) $res->json('data.account_id');
        $this->assertTrue((bool) DB::table('provider_accounts')->where('id', $accountId)->value('connector_enabled'));
        $this->assertTrue(app(VaultService::class)->hasConnectorCredentials('provider_account', $accountId));
        $res->assertJsonMissingPath('data.test.token');
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'einvoice.connected')->exists());

        $this->getJson('/api/v1/admin/providers/einvoice')->assertOk()
            ->assertJsonPath('data.connected', true)->assertJsonPath('data.connector', 'nubefact');
    }

    public function test_ruc_not_in_fiscal_data_does_not_enable(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $this->postJson('/api/v1/admin/providers/einvoice/connect', $this->creds('20999999999'))
            ->assertOk()->assertJsonPath('data.connected', false)->assertJsonPath('data.test.ok', false);
    }

    public function test_connect_requires_update_permission(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser([]));
        $this->postJson('/api/v1/admin/providers/einvoice/connect', $this->creds(self::RUC))->assertStatus(403);
    }

    public function test_connect_validates_missing_fields(): void
    {
        $this->postJson('/api/v1/admin/providers/einvoice/connect', ['connector' => 'nubefact', 'credentials' => ['ruc' => self::RUC]])
            ->assertStatus(422);
    }
}
