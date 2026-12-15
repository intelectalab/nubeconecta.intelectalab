<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Domains\Jobs\SyncDomains;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/** Job programado SyncDomains: refresco de solo lectura contra el registrador. */
final class SyncDomainsTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const INFO_XML = '<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse>'
        .'<DomainGetInfoResult DomainName="x.com" IsLocked="true">'
        .'<DnsDetails><Nameserver>ns1.test.com</Nameserver><Nameserver>ns2.test.com</Nameserver></DnsDetails>'
        .'<DomainDetails><ExpiredDate>06/15/2027</ExpiredDate></DomainDetails>'
        .'</DomainGetInfoResult></CommandResponse></ApiResponse>';

    private const CREDS = ['api_user' => 'ncuser', 'api_key' => 'NC-SECRET-KEY', 'username' => 'ncuser', 'client_ip' => '1.2.3.4'];

    private function account(string $label, string $connector = 'namecheap', bool $enabled = true, string $status = 'active'): ProviderAccount
    {
        $provider = Provider::query()->create(['code' => 'P'.substr(md5($label), 0, 6), 'name' => 'Prov '.$label, 'type' => 'registrar']);
        $account = ProviderAccount::query()->create(['provider_id' => $provider->id, 'label' => $label, 'connector' => $connector, 'connector_enabled' => $enabled, 'status' => $status]);
        app(VaultService::class)->storeConnectorCredentials('provider_account', (string) $account->id, 'api_token', 'Credencial '.$label, self::CREDS);

        return $account;
    }

    private function domain(ProviderAccount $account, string $name): Domain
    {
        return Domain::query()->create([
            'name' => $name, 'tld' => 'com', 'provider_account_id' => $account->id, 'holder' => 'company', 'status' => 'active',
        ]);
    }

    public function test_syncs_domains_of_active_api_registrar_account(): void
    {
        $account = $this->account('NC1');
        $a = $this->domain($account, 'uno.com');
        $b = $this->domain($account, 'dos.com');
        Http::fake(['*' => Http::response(self::INFO_XML)]);

        $result = (new SyncDomains)->handle(app(\App\Modules\Domains\Services\RegistrarSyncService::class), app(CurrentOrganization::class));

        $this->assertSame(['accounts' => 1, 'domains' => 2, 'updated' => 2, 'failed' => 0], $result);
        foreach ([$a, $b] as $d) {
            $d->refresh();
            $this->assertNotNull($d->last_synced_at);
            $this->assertSame('2027-06-15', $d->registry_expires_at->toDateString());
            $this->assertSame(['ns1.test.com', 'ns2.test.com'], $d->nameservers);
        }
    }

    public function test_skips_disabled_inactive_and_non_registrar_accounts(): void
    {
        $disabled = $this->account('OFF', enabled: false);
        $inactive = $this->account('SUS', status: 'suspended');
        $other = $this->account('WHM', connector: 'whm');
        $domains = [$this->domain($disabled, 'a.com'), $this->domain($inactive, 'b.com'), $this->domain($other, 'c.com')];
        Http::fake();

        $result = (new SyncDomains)->handle(app(\App\Modules\Domains\Services\RegistrarSyncService::class), app(CurrentOrganization::class));

        $this->assertSame(['accounts' => 0, 'domains' => 0, 'updated' => 0, 'failed' => 0], $result);
        Http::assertNothingSent();
        foreach ($domains as $d) {
            $this->assertNull($d->refresh()->last_synced_at);
        }
    }

    public function test_walks_accounts_across_organizations_setting_org_per_account(): void
    {
        $org = app(CurrentOrganization::class);
        $firstOrg = (string) $org->id();
        $first = $this->domain($this->account('ORG1'), 'org1.com');

        $secondOrg = (string) \Illuminate\Support\Str::uuid();
        $row = (array) DB::table('organizations')->where('id', $firstOrg)->first();
        $row['id'] = $secondOrg;
        foreach (['subdomain', 'slug', 'domain', 'code'] as $unique) {
            if (array_key_exists($unique, $row)) {
                $row[$unique] = $unique === 'subdomain' ? null : $secondOrg;
            }
        }
        DB::table('organizations')->insert($row);
        $org->set($secondOrg);
        $second = $this->domain($this->account('ORG2'), 'org2.com');

        $org->set($firstOrg);
        Http::fake(['*' => Http::response(self::INFO_XML)]);

        $result = (new SyncDomains)->handle(app(\App\Modules\Domains\Services\RegistrarSyncService::class), $org);

        $this->assertSame(['accounts' => 2, 'domains' => 2, 'updated' => 2, 'failed' => 0], $result);
        $this->assertNotNull(Domain::withoutGlobalScopes()->findOrFail($first->id)->last_synced_at);
        $this->assertNotNull(Domain::withoutGlobalScopes()->findOrFail($second->id)->last_synced_at);
    }
}
