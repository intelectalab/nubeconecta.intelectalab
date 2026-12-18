<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Providers\Contracts\OrgConnectorCredentials;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Aprovisionamiento POR ORGANIZACIÓN (W1): las credenciales del conector salen del
 * `provider_account` de la organización del servicio, nunca de otra org ni globales.
 */
final class OrgConnectorProvisioningTest extends IdentityTestCase
{
    private function makeOrg(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $id, 'name' => ucfirst($slug), 'slug' => $slug, 'kind' => 'tenant']);

        return $id;
    }

    /** Crea un proveedor + cuenta con conector y guarda sus credenciales en la Bóveda de esa org. */
    private function whmAccount(string $orgId, string $host, bool $enabled = true, string $connector = 'whm'): void
    {
        $providerId = (string) Str::uuid();
        DB::table('providers')->insert(['id' => $providerId, 'organization_id' => $orgId, 'code' => 'prov-'.substr($providerId, 0, 8), 'name' => 'Proveedor', 'type' => 'hosting']);
        $accountId = (string) Str::uuid();
        DB::table('provider_accounts')->insert([
            'id' => $accountId, 'organization_id' => $orgId, 'provider_id' => $providerId,
            'label' => 'Cuenta '.$host, 'connector' => $connector, 'connector_enabled' => $enabled, 'status' => 'active',
        ]);

        app(CurrentOrganization::class)->set($orgId);
        app(VaultService::class)->storeConnectorCredentials(
            'provider_account', $accountId, 'whm', 'Cred '.$host,
            ['host' => $host, 'username' => 'root', 'token' => 'tok-'.$host], 'root',
        );
    }

    public function test_credentials_resolve_per_organization_without_cross_org_leak(): void
    {
        $orgA = $this->makeOrg('reseller-a');
        $orgB = $this->makeOrg('reseller-b');
        $orgNone = $this->makeOrg('reseller-sin-cuenta');
        $this->whmAccount($orgA, 'a.whm.test');
        $this->whmAccount($orgB, 'b.whm.test');

        $resolver = app(OrgConnectorCredentials::class);

        // Cada org resuelve SU credencial (en su propio contexto, como el aprovisionamiento real).
        app(CurrentOrganization::class)->set($orgA);
        $this->assertSame('a.whm.test', $resolver->forOrganization($orgA, 'whm')['host']);
        app(CurrentOrganization::class)->set($orgB);
        $this->assertSame('b.whm.test', $resolver->forOrganization($orgB, 'whm')['host']);

        // Una org sin cuenta → null (el provisioner caería a manual).
        app(CurrentOrganization::class)->set($orgNone);
        $this->assertNull($resolver->forOrganization($orgNone, 'whm'));
    }

    public function test_disabled_or_wrong_connector_resolves_to_null(): void
    {
        $org = $this->makeOrg('reseller-c');
        $this->whmAccount($org, 'c.whm.test', enabled: false);   // conector no habilitado
        $resolver = app(OrgConnectorCredentials::class);

        app(CurrentOrganization::class)->set($org);
        $this->assertNull($resolver->forOrganization($org, 'whm'));        // deshabilitado
        $this->assertNull($resolver->forOrganization($org, 'contabo'));    // conector distinto
    }

    public function test_gateways_build_whm_connector_only_when_account_exists(): void
    {
        $orgWith = $this->makeOrg('reseller-d');
        $orgWithout = $this->makeOrg('reseller-e');
        $this->whmAccount($orgWith, 'd.whm.test');

        $gateways = app(OrgConnectorGateways::class);

        app(CurrentOrganization::class)->set($orgWith);
        $this->assertInstanceOf(WhmConnector::class, $gateways->whmForOrg($orgWith));

        app(CurrentOrganization::class)->set($orgWithout);
        $this->assertNull($gateways->whmForOrg($orgWithout));
    }
}
