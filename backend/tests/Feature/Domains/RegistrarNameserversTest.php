<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Models\User;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Acción "Apuntar a mi hosting": empuja los nameservers (DNS1/DNS2) al registrador
 * real (Namecheap) y sella el cambio localmente. Requiere escritura habilitada en
 * la cuenta (write_enabled) y que el conector admita 'nameservers'.
 */
final class RegistrarNameserversTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    /** Conecta una cuenta de registrador Namecheap con credenciales en la Bóveda. */
    private function namecheapAccount(bool $writeEnabled = true): ProviderAccount
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'NC', 'name' => 'Namecheap', 'type' => 'registrar'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta Namecheap'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'namecheap',
            'connector_enabled' => true,
            'credentials' => ['api_user' => 'ncuser', 'api_key' => 'NC-SECRET-KEY', 'username' => 'ncuser', 'client_ip' => '1.2.3.4'],
        ])->assertOk();

        $model = ProviderAccount::query()->findOrFail($account['id']);
        $model->write_enabled = $writeEnabled;
        $model->save();

        return $model;
    }

    private function domainFor(ProviderAccount $account): Domain
    {
        return Domain::query()->create([
            'name' => 'ejemplo.com', 'tld' => 'com', 'provider_account_id' => $account->id,
            'holder' => 'company', 'status' => 'active',
        ]);
    }

    public function test_applies_explicit_nameservers_and_seals_locally(): void
    {
        $account = $this->namecheapAccount();
        $domain = $this->domainFor($account);
        Http::fake(['*' => Http::response('<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse/></ApiResponse>')]);

        $this->postJson("/api/v1/admin/domains/{$domain->id}/nameservers", [
            'nameservers' => ['ns1.alojaplus.com', 'ns2.alojaplus.com'],
        ])->assertOk()->assertJsonPath('data.nameservers', ['ns1.alojaplus.com', 'ns2.alojaplus.com']);

        $domain->refresh();
        $this->assertSame(['ns1.alojaplus.com', 'ns2.alojaplus.com'], $domain->nameservers);
        $this->assertSame('api', $domain->sync_mode);
        Http::assertSent(fn (Request $r) => $r['Command'] === 'namecheap.domains.dns.setCustom'
            && $r['SLD'] === 'ejemplo' && $r['TLD'] === 'com' && $r['Nameservers'] === 'ns1.alojaplus.com,ns2.alojaplus.com');
        $this->assertDatabaseHas('audit_events', ['action' => 'domain.nameservers.set', 'entity_id' => $domain->id]);
    }

    public function test_uses_configured_default_nameservers_when_none_sent(): void
    {
        config(['hub.registrars.default_nameservers' => ['dns1.alojaplus.com', 'dns2.alojaplus.com']]);
        $account = $this->namecheapAccount();
        $domain = $this->domainFor($account);
        Http::fake(['*' => Http::response('<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse/></ApiResponse>')]);

        $this->postJson("/api/v1/admin/domains/{$domain->id}/nameservers", [])
            ->assertOk()->assertJsonPath('data.nameservers', ['dns1.alojaplus.com', 'dns2.alojaplus.com']);

        Http::assertSent(fn (Request $r) => $r['Nameservers'] === 'dns1.alojaplus.com,dns2.alojaplus.com');
    }

    public function test_rejects_when_write_disabled(): void
    {
        $account = $this->namecheapAccount(writeEnabled: false);
        $domain = $this->domainFor($account);
        Http::fake();

        $this->postJson("/api/v1/admin/domains/{$domain->id}/nameservers", [
            'nameservers' => ['ns1.a.com', 'ns2.a.com'],
        ])->assertStatus(400);

        Http::assertNothingSent();
        $this->assertSame('manual', $domain->refresh()->sync_mode);
    }

    public function test_rejects_domain_without_registrar_account(): void
    {
        $domain = Domain::query()->create(['name' => 'suelto.com', 'tld' => 'com', 'holder' => 'company', 'status' => 'active']);
        Http::fake();

        $this->postJson("/api/v1/admin/domains/{$domain->id}/nameservers", [
            'nameservers' => ['ns1.a.com', 'ns2.a.com'],
        ])->assertStatus(400);

        Http::assertNothingSent();
    }

    public function test_rejects_when_no_default_and_none_sent(): void
    {
        config(['hub.registrars.default_nameservers' => []]);
        $account = $this->namecheapAccount();
        $domain = $this->domainFor($account);
        Http::fake();

        $this->postJson("/api/v1/admin/domains/{$domain->id}/nameservers", [])
            ->assertStatus(400);

        Http::assertNothingSent();
    }
}
