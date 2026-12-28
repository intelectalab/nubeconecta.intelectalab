<?php

declare(strict_types=1);

namespace Tests\Feature\Automation;

use App\Modules\Automation\Models\ExternalMigration;
use App\Modules\Automation\Services\Readers\WhmReader;
use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Lector WHM del importador §28: lee `listaccts` del WHM de la organización (Bóveda)
 * y normaliza cada cuenta cPanel en cliente, servicio y dominio. No escribe en destino.
 */
final class WhmReaderTest extends TestCase
{
    private function migration(): ExternalMigration
    {
        $m = new ExternalMigration;
        $m->forceFill([
            'id' => '01a29999-0000-7000-8000-000000000001',
            'organization_id' => '01a29999-0000-7000-8000-0000000000aa',
            'source_system' => 'whm',
            'source_kind' => 'api',
            'entities' => ['customers', 'services', 'domains'],
        ]);

        return $m;
    }

    private function readerSeeing(array $accounts): WhmReader
    {
        Http::fake([
            '*/json-api/listaccts*' => Http::response([
                'metadata' => ['result' => 1, 'reason' => 'OK'],
                'data' => ['acct' => $accounts],
            ], 200),
        ]);

        $connector = new WhmConnector(['host' => 'whm.test', 'username' => 'reseller', 'token' => 'tok', 'verify_tls' => false]);

        $gateways = new class($connector) implements OrgConnectorGateways
        {
            public function __construct(private readonly WhmConnector $c) {}

            public function whmForOrg(string $organizationId): ?WhmGateway
            {
                return $this->c;
            }

            public function vpsForOrg(string $organizationId): ?VpsGateway
            {
                return null;
            }

            public function objectStorageForOrg(string $organizationId): ?ObjectStorageGateway
            {
                return null;
            }
        };

        return new WhmReader($gateways);
    }

    public function test_supports_only_whm_api(): void
    {
        $reader = $this->readerSeeing([]);
        $this->assertTrue($reader->supports($this->migration()));

        $csv = new ExternalMigration;
        $csv->forceFill(['source_system' => 'csv', 'source_kind' => 'csv_bundle']);
        $this->assertFalse($reader->supports($csv));
    }

    public function test_analyze_counts_accounts_per_entity(): void
    {
        $reader = $this->readerSeeing([
            ['user' => 'juan', 'domain' => 'juan.pe', 'email' => 'juan@correo.pe', 'plan' => 'Plan 5GB', 'suspended' => 0],
            ['user' => 'ana', 'domain' => 'ana.com', 'email' => 'ana@correo.pe', 'plan' => 'VPS 2', 'suspended' => 1],
            ['user' => '', 'domain' => 'sinusuario.pe', 'email' => '', 'plan' => 'X', 'suspended' => 0], // se descarta
        ]);

        $out = $reader->analyze($this->migration());
        $this->assertSame(2, $out['counts']['customers']); // la cuenta sin usuario no cuenta
        $this->assertSame(2, $out['counts']['services']);
        $this->assertSame(2, $out['counts']['domains']);
        $this->assertContains('plan', $out['mapping']['source_fields']);
    }

    public function test_records_normalize_each_entity(): void
    {
        $reader = $this->readerSeeing([
            ['user' => 'juan', 'domain' => 'juan.pe', 'email' => 'juan@correo.pe', 'plan' => 'Plan 5GB', 'suspended' => 0, 'ip' => '1.2.3.4', 'startdate' => '2024-01-01'],
            ['user' => 'ana', 'domain' => 'ana.com', 'email' => 'ana@correo.pe', 'plan' => 'VPS 2', 'suspended' => 1],
        ]);
        $m = $this->migration();

        $customers = iterator_to_array($reader->records($m, 'customers'));
        $this->assertCount(2, $customers);
        $this->assertSame('juan@correo.pe', $customers[0]['data']['name']); // nombre = correo si existe
        $this->assertSame('juan', $customers[0]['data']['external_ref']);
        $this->assertNotEmpty($customers[0]['sha256']);

        $services = iterator_to_array($reader->records($m, 'services'));
        $this->assertSame('Plan 5GB', $services[0]['data']['plan']);
        $this->assertSame('active', $services[0]['data']['status']);
        $this->assertSame('suspended', $services[1]['data']['status']); // ana suspendida
        $this->assertSame('Hosting cPanel', $services[0]['data']['product']);

        $domains = iterator_to_array($reader->records($m, 'domains'));
        $this->assertSame('juan.pe', $domains[0]['data']['domain']);
        $this->assertSame('juan', $domains[0]['data']['service_ref']);
    }

    public function test_fails_clearly_when_org_has_no_whm_connector(): void
    {
        $gateways = new class implements OrgConnectorGateways
        {
            public function whmForOrg(string $organizationId): ?WhmGateway
            {
                return null; // la organización no tiene WHM en su Bóveda
            }

            public function vpsForOrg(string $organizationId): ?VpsGateway
            {
                return null;
            }

            public function objectStorageForOrg(string $organizationId): ?ObjectStorageGateway
            {
                return null;
            }
        };
        $reader = new WhmReader($gateways);

        $this->expectException(ProblemException::class);
        iterator_to_array($reader->records($this->migration(), 'customers'));
    }
}
