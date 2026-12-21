<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\ProviderAccount;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/** Portal: cambio guiado de servidores DNS del dominio del cliente. */
final class PortalNameserversTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $customer;
    private string $customerId;
    private string $otherCustomerId;

    private const OK_XML = '<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse/></ApiResponse>';

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($admin);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad DNS SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-dns', 'name' => 'Marca DNS', 'portal_domain' => 'portal.dns.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customerId = $this->makeCustomer($brand, '20100070970', 'Cliente DNS SAC');
        $this->otherCustomerId = $this->makeCustomer($brand, '20131312955', 'Otro Cliente SAC');
        $contactId = $this->postJson("/api/v1/admin/customers/{$this->customerId}/contacts", [
            'name' => 'Contacto', 'email' => 'c@dns.test', 'roles' => ['administrative'], 'portal_role' => 'customer_admin',
        ])->assertCreated()->json('data.id');
        $this->customer = User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id);
    }

    private function makeCustomer(string $brand, string $ruc, string $name): string
    {
        return $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $ruc,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand,
        ])->assertCreated()->json('data.id');
    }

    private function account(bool $writeEnabled = true): ProviderAccount
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'NC', 'name' => 'Namecheap', 'type' => 'registrar'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta Namecheap'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'], 'connector' => 'namecheap', 'connector_enabled' => true,
            'credentials' => ['api_user' => 'ncuser', 'api_key' => 'NC-SECRET-KEY', 'username' => 'ncuser', 'client_ip' => '1.2.3.4'],
        ])->assertOk();
        $model = ProviderAccount::query()->findOrFail($account['id']);
        $model->write_enabled = $writeEnabled;
        $model->save();

        return $model;
    }

    private function domain(ProviderAccount $account, ?string $customerId = null): Domain
    {
        return Domain::query()->create([
            'name' => 'ejemplo.com', 'tld' => 'com', 'provider_account_id' => $account->id,
            'customer_id' => $customerId ?? $this->customerId, 'holder' => 'company', 'status' => 'active',
        ]);
    }

    private function asCustomer(): void
    {
        $this->asUser($this->customer);
    }

    private function asUser(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    /** Un usuario de cliente NO administrador (customer_user). */
    private function customerUser(): User
    {
        $contactId = $this->postJson("/api/v1/admin/customers/{$this->customerId}/contacts", [
            'name' => 'Usuario', 'email' => 'u@dns.test', 'roles' => ['technical'], 'portal_role' => 'customer_user',
        ])->assertCreated()->json('data.id');

        return User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id);
    }

    public function test_hosting_mode_applies_config_defaults(): void
    {
        config(['hub.registrars.default_nameservers' => ['ns1.hosting.test', 'ns2.hosting.test']]);
        $domain = $this->domain($this->account());
        Http::fake(['*' => Http::response(self::OK_XML)]);
        $this->asCustomer();

        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'hosting'])
            ->assertOk()->assertJsonPath('data.nameservers', ['ns1.hosting.test', 'ns2.hosting.test']);

        $this->assertSame(['ns1.hosting.test', 'ns2.hosting.test'], $domain->refresh()->nameservers);
        Http::assertSent(fn (Request $r) => $r['Nameservers'] === 'ns1.hosting.test,ns2.hosting.test');

        $this->getJson("/api/v1/portal/domains/{$domain->id}")
            ->assertOk()->assertJsonPath('data.can_manage_dns', true)
            ->assertJsonPath('data.hosting_nameservers', ['ns1.hosting.test', 'ns2.hosting.test']);
    }

    public function test_custom_mode_applies_sent_nameservers(): void
    {
        $domain = $this->domain($this->account());
        Http::fake(['*' => Http::response(self::OK_XML)]);
        $this->asCustomer();

        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com', 'ns2.mio.com']])
            ->assertOk()->assertJsonPath('data.nameservers', ['ns1.mio.com', 'ns2.mio.com']);

        $this->assertSame(['ns1.mio.com', 'ns2.mio.com'], $domain->refresh()->nameservers);
    }

    public function test_other_customers_domain_is_404(): void
    {
        $domain = $this->domain($this->account(), $this->otherCustomerId);
        Http::fake();
        $this->asCustomer();

        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com', 'ns2.mio.com']])
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_custom_mode_needs_two_valid_nameservers(): void
    {
        $domain = $this->domain($this->account());
        Http::fake();
        $this->asCustomer();

        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com']])->assertStatus(422);
        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom'])->assertStatus(422);
        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com', 'no es host']])->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_write_disabled_returns_clear_error(): void
    {
        $domain = $this->domain($this->account(writeEnabled: false));
        Http::fake();
        $this->asCustomer();

        $res = $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com', 'ns2.mio.com']])
            ->assertStatus(400);
        // P4: el detalle de operador («Servicios externos») no se filtra al cliente.
        $this->assertStringNotContainsString('Servicios externos', (string) $res->getContent());
        $this->getJson("/api/v1/portal/domains/{$domain->id}")->assertJsonPath('data.can_manage_dns', false);

        Http::assertNothingSent();
    }

    /** P1: un usuario de cliente no administrador no puede cambiar los DNS ni ve el editor. */
    public function test_customer_user_cannot_change_dns(): void
    {
        $domain = $this->domain($this->account());
        $user = $this->customerUser();
        Http::fake();
        $this->asUser($user);

        $this->getJson("/api/v1/portal/domains/{$domain->id}")->assertOk()->assertJsonPath('data.can_manage_dns', false);
        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com', 'ns2.mio.com']])
            ->assertStatus(403);

        Http::assertNothingSent();
    }

    /** P4: un dominio que no está activo no se gestiona desde el portal (sin llamar al registrador). */
    public function test_inactive_domain_cannot_change_nameservers(): void
    {
        $domain = $this->domain($this->account());
        $domain->forceFill(['status' => 'expired'])->save();
        Http::fake();
        $this->asCustomer();

        $this->postJson("/api/v1/portal/domains/{$domain->id}/nameservers", ['mode' => 'custom', 'nameservers' => ['ns1.mio.com', 'ns2.mio.com']])
            ->assertStatus(409);

        Http::assertNothingSent();
    }
}
