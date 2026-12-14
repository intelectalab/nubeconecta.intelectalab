<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Models\User;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/** Importación de dominios desde el registrador (conector Namecheap simulado con Http::fake). */
final class DomainImportTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    private function account(): ProviderAccount
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'NC', 'name' => 'Namecheap', 'type' => 'registrar'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta Namecheap'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'namecheap', 'connector_enabled' => true,
            'credentials' => ['api_user' => 'ncuser', 'api_key' => 'NC-SECRET-KEY', 'username' => 'ncuser', 'client_ip' => '1.2.3.4'],
        ])->assertOk();

        return ProviderAccount::query()->findOrFail($account['id']);
    }

    private function fakeList(): void
    {
        Http::fake(['*' => Http::response('<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse><DomainGetListResult>'
            .'<Domain Name="creativepackperu.com" Expires="01/15/2027" IsLocked="true"/>'
            .'<Domain Name="Foo.com.pe" Expires="03/02/2027" IsLocked="false"/>'
            .'<Domain Name="tienda.net" Expires="05/20/2027" IsLocked="true"/>'
            .'</DomainGetListResult></CommandResponse></ApiResponse>')]);
    }

    public function test_imports_new_domains_unassigned_with_correct_name_and_tld(): void
    {
        $account = $this->account();
        $this->fakeList();

        $this->postJson("/api/v1/admin/provider-accounts/{$account->id}/import-domains")
            ->assertOk()->assertJsonPath('data.total', 3)->assertJsonPath('data.created', 3)->assertJsonPath('data.skipped', 0);

        $this->assertSame(3, Domain::query()->count());
        $pe = Domain::query()->where('name', 'foo.com.pe')->firstOrFail();
        $this->assertSame('com.pe', $pe->tld);
        $this->assertFalse($pe->lock);
        $this->assertSame('com', Domain::query()->where('name', 'creativepackperu.com')->firstOrFail()->tld);
        foreach (Domain::query()->get() as $d) {
            $this->assertSame($account->id, $d->provider_account_id);
            $this->assertNull($d->customer_id);
            $this->assertContains($d->status, Domain::STATUSES);
            $this->assertSame('api', $d->sync_mode);
            $this->assertNotNull($d->registry_expires_at);
        }
        $this->assertDatabaseHas('audit_events', ['action' => 'domain.imported']);
    }

    public function test_reimport_does_not_duplicate(): void
    {
        $account = $this->account();
        $this->fakeList();
        $this->postJson("/api/v1/admin/provider-accounts/{$account->id}/import-domains")->assertOk();
        $this->postJson("/api/v1/admin/provider-accounts/{$account->id}/import-domains")
            ->assertOk()->assertJsonPath('data.created', 0)->assertJsonPath('data.skipped', 3);

        $this->assertSame(3, Domain::query()->count());
    }

    public function test_existing_domain_from_other_origin_is_not_duplicated(): void
    {
        $account = $this->account();
        Domain::query()->create(['name' => 'tienda.net', 'tld' => 'net', 'holder' => 'company', 'status' => 'active']);
        $this->fakeList();

        $this->postJson("/api/v1/admin/provider-accounts/{$account->id}/import-domains")
            ->assertOk()->assertJsonPath('data.created', 2)->assertJsonPath('data.skipped', 1);

        $this->assertSame(1, Domain::query()->where('name', 'tienda.net')->count());
    }

    public function test_registrar_error_returns_400(): void
    {
        $account = $this->account();
        Http::fake(['*' => Http::response('<ApiResponse Status="ERROR" xmlns="http://api.namecheap.com/xml.response"><Errors><Error Number="1011102">API Key is invalid</Error></Errors></ApiResponse>')]);

        $this->postJson("/api/v1/admin/provider-accounts/{$account->id}/import-domains")->assertStatus(400);
        $this->assertSame(0, Domain::query()->count());
    }
}
