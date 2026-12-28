<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Contracts\HostingAccountLister;
use App\Modules\Inventory\Contracts\ServerLister;
use App\Modules\Inventory\Services\ProviderResourceSyncService;
use App\Modules\Providers\Jobs\SyncProviderResources;
use App\Modules\Providers\Services\ProviderIntegrationManager;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Historia 547: sincronizar cuentas de hosting y servidores desde el proveedor,
 * en solo lectura, reconciliando `resources` de forma idempotente por id externo
 * y creando una tarea asistida cuando el conector no soporta el listado.
 */
final class ProviderResourceSyncTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    private function account(string $type, string $code, string $label): string
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => $code, 'name' => $label, 'type' => $type])->assertCreated()->json('data');

        return $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => $label])->assertCreated()->json('data.id');
    }

    private function hostingConnector(array $capabilities, array $accounts, bool $ok = true): HostingAccountLister
    {
        return new class($capabilities, $accounts, $ok) implements HostingAccountLister
        {
            public function __construct(private array $caps, private array $accts, private bool $ok) {}

            public function capabilities(): array
            {
                return $this->caps;
            }

            public function listAccountsResult(): array
            {
                return $this->ok ? ['ok' => true, 'accounts' => $this->accts] : ['ok' => false, 'error' => 'WHM caído'];
            }
        };
    }

    private function serverConnector(array $capabilities, array $instances, bool $ok = true): ServerLister
    {
        return new class($capabilities, $instances, $ok) implements ServerLister
        {
            public function __construct(private array $caps, private array $instances, private bool $ok) {}

            public function capabilities(): array
            {
                return $this->caps;
            }

            public function listInstances(): array
            {
                return $this->ok ? ['ok' => true, 'instances' => $this->instances] : ['ok' => false, 'error' => 'Contabo caído'];
            }
        };
    }

    public function test_sync_hosting_reconciles_idempotently_and_marks_missing(): void
    {
        $service = app(ProviderResourceSyncService::class);
        $account = $this->account('hosting', 'WHM', 'cPanel/WHM');
        $other = $this->account('hosting', 'WH2', 'Otro hosting');

        // Una cuenta en el otro proveedor: la sincronización del primero no debe tocarla.
        $service->syncHosting($other, 'Otro hosting', $this->hostingConnector(['list_accounts'], [['user' => 'otro', 'domain' => 'otro.pe']]));

        $caps = ['list_accounts'];
        $two = [['user' => 'cli1', 'domain' => 'uno.pe', 'suspended' => 0], ['user' => 'cli2', 'domain' => 'dos.pe', 'suspended' => 1]];

        $first = $service->syncHosting($account, 'cPanel/WHM', $this->hostingConnector($caps, $two));
        $this->assertTrue($first['ok']);
        $this->assertSame(['created' => 2, 'updated' => 0, 'not_found' => 0, 'total' => 2], array_intersect_key($first, array_flip(['created', 'updated', 'not_found', 'total'])));
        $this->assertDatabaseHas('resources', ['provider_account_id' => $account, 'type' => 'hosting_account', 'external_id' => 'cli1', 'name' => 'uno.pe', 'status' => 'active', 'sync_mode' => 'api']);
        $this->assertDatabaseHas('resources', ['provider_account_id' => $account, 'type' => 'hosting_account', 'external_id' => 'cli2', 'status' => 'suspended']);

        // Idempotente: re-sincronizar los mismos dos no crea duplicados, solo actualiza.
        $second = $service->syncHosting($account, 'cPanel/WHM', $this->hostingConnector($caps, $two));
        $this->assertSame(['created' => 0, 'updated' => 2, 'not_found' => 0, 'total' => 2], array_intersect_key($second, array_flip(['created', 'updated', 'not_found', 'total'])));
        $this->assertSame(2, DB::table('resources')->where('provider_account_id', $account)->where('type', 'hosting_account')->count());

        // El proveedor ya no reporta cli2 → se marca no encontrado (no se borra).
        $third = $service->syncHosting($account, 'cPanel/WHM', $this->hostingConnector($caps, [$two[0]]));
        $this->assertSame(1, $third['not_found']);
        $this->assertSame('not_found', DB::table('resources')->where('provider_account_id', $account)->where('external_id', 'cli2')->value('status'));

        // El recurso del otro proveedor sigue activo (aislamiento por proveedor y organización).
        $this->assertSame('active', DB::table('resources')->where('provider_account_id', $other)->where('external_id', 'otro')->value('status'));
    }

    public function test_sync_without_list_capability_creates_assisted_task(): void
    {
        $service = app(ProviderResourceSyncService::class);
        $account = $this->account('hosting', 'WHM', 'cPanel/WHM');

        // El conector no anuncia 'list_accounts' y jamás debe llamarse al listado ($ok=false lo delataría si se llamara).
        $result = $service->syncHosting($account, 'cPanel/WHM', $this->hostingConnector([], [['user' => 'x']], ok: false));

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['assisted']);
        $this->assertDatabaseHas('tasks', ['source_type' => 'sync', 'source_id' => $account]);
        $this->assertSame(0, DB::table('resources')->where('provider_account_id', $account)->count());
    }

    public function test_sync_servers_imports_instances_from_contabo(): void
    {
        $service = app(ProviderResourceSyncService::class);
        $account = $this->account('cloud', 'CTB', 'Contabo');

        $instances = [
            ['instanceId' => 'v-100', 'displayName' => 'web-1', 'status' => 'running', 'region' => 'EU', 'cpuCores' => 4, 'ramMb' => 8192, 'ipConfig' => ['v4' => ['ip' => '203.0.113.9']]],
            ['instanceId' => 'v-200', 'name' => 'db-1', 'status' => 'stopped', 'region' => 'US'],
        ];
        $result = $service->syncServers($account, 'Contabo', $this->serverConnector(['list_instances'], $instances));

        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['created']);
        $this->assertDatabaseHas('resources', ['provider_account_id' => $account, 'type' => 'server', 'external_id' => 'v-100', 'name' => 'web-1', 'status' => 'active', 'sync_mode' => 'api']);
        $this->assertDatabaseHas('resources', ['provider_account_id' => $account, 'type' => 'server', 'external_id' => 'v-200', 'status' => 'stopped']);
        $specs = json_decode((string) DB::table('resources')->where('provider_account_id', $account)->where('external_id', 'v-100')->value('specs'), true);
        $this->assertSame('203.0.113.9', $specs['ipv4']);
        $this->assertSame(4, $specs['cpu']);
    }

    public function test_sync_fails_closed_without_marking_not_found_when_provider_errors(): void
    {
        $service = app(ProviderResourceSyncService::class);
        $account = $this->account('hosting', 'WHM', 'cPanel/WHM');
        $service->syncHosting($account, 'cPanel/WHM', $this->hostingConnector(['list_accounts'], [['user' => 'cli1', 'domain' => 'uno.pe']]));

        // El proveedor falla: no se marca nada como no encontrado.
        $result = $service->syncHosting($account, 'cPanel/WHM', $this->hostingConnector(['list_accounts'], [], ok: false));
        $this->assertFalse($result['ok']);
        $this->assertSame('active', DB::table('resources')->where('provider_account_id', $account)->where('external_id', 'cli1')->value('status'));
    }

    public function test_whm_sync_endpoint_populates_resources_through_the_manager(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'WHM', 'name' => 'cPanel/WHM', 'type' => 'hosting'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Servidor principal'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'whm',
            'connector_enabled' => true,
            'credentials' => ['host' => 'whm.example.com', 'username' => 'root', 'token' => 'WHM-TOKEN-XYZ'],
        ])->assertOk();

        Http::fake(['whm.example.com:2087/*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['acct' => [
            ['user' => 'cli1', 'domain' => 'uno.pe', 'suspended' => 0],
            ['user' => 'cli2', 'domain' => 'dos.pe', 'suspended' => 0],
        ]]])]);

        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/sync")->assertOk();

        $this->assertSame(2, DB::table('resources')->where('provider_account_id', $account['id'])->where('type', 'hosting_account')->count());
        $this->assertNotNull(DB::table('provider_accounts')->where('id', $account['id'])->value('last_synced_at'));
    }

    public function test_digitalocean_sync_endpoint_imports_droplets_through_the_manager(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'DO', 'name' => 'DigitalOcean', 'type' => 'cloud'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta DO'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'digitalocean',
            'connector_enabled' => true,
            'credentials' => ['token' => 'dop_v1_tok'],
        ])->assertOk();

        config(['hub.provisioning.vps.digitalocean.api_url' => 'https://api.digitalocean.test']);
        Http::fake(['api.digitalocean.test/v2/droplets*' => Http::response([
            'droplets' => [
                ['id' => 111, 'name' => 'web-1', 'status' => 'active', 'size_slug' => 's-1vcpu-1gb', 'vcpus' => 1, 'memory' => 1024, 'disk' => 25, 'region' => ['slug' => 'nyc3'], 'networks' => ['v4' => [['type' => 'public', 'ip_address' => '203.0.113.9']]]],
                ['id' => 222, 'name' => 'db-1', 'status' => 'off', 'size_slug' => 's-2vcpu-2gb', 'region' => ['slug' => 'ams3']],
            ],
            'links' => [], 'meta' => ['total' => 2],
        ])]);

        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/sync")->assertOk();

        $this->assertSame(2, DB::table('resources')->where('provider_account_id', $account['id'])->where('type', 'server')->count());
        $this->assertDatabaseHas('resources', ['provider_account_id' => $account['id'], 'type' => 'server', 'external_id' => '111', 'name' => 'web-1', 'status' => 'active', 'sync_mode' => 'api']);
        $this->assertSame('stopped', DB::table('resources')->where('provider_account_id', $account['id'])->where('external_id', '222')->value('status'));
        $this->assertNotNull(DB::table('provider_accounts')->where('id', $account['id'])->value('last_synced_at'));
    }

    public function test_aws_sync_endpoint_imports_instances_through_the_manager(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'AWS', 'name' => 'Amazon Web Services', 'type' => 'cloud'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta AWS'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 'aws',
            'connector_enabled' => true,
            'credentials' => ['access_key_id' => 'AKIAEXAMPLE', 'secret_access_key' => 'secretkey', 'region' => 'us-east-1'],
        ])->assertOk();

        config(['hub.provisioning.vps.aws.endpoint' => 'https://ec2.aws.test']);
        Http::fake(['ec2.aws.test' => Http::response(
            '<DescribeInstancesResponse xmlns="http://ec2.amazonaws.com/doc/2016-11-15/"><reservationSet><item><instancesSet>'
            .'<item><instanceId>i-111</instanceId><instanceType>t3.micro</instanceType><instanceState><name>running</name></instanceState><ipAddress>54.1.2.3</ipAddress><tagSet><item><key>Name</key><value>web-1</value></item></tagSet></item>'
            .'<item><instanceId>i-222</instanceId><instanceType>t3.small</instanceType><instanceState><name>stopped</name></instanceState></item>'
            .'</instancesSet></item></reservationSet></DescribeInstancesResponse>',
            200, ['Content-Type' => 'text/xml'],
        )]);

        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/sync")->assertOk();

        $this->assertSame(2, DB::table('resources')->where('provider_account_id', $account['id'])->where('type', 'server')->count());
        $this->assertDatabaseHas('resources', ['provider_account_id' => $account['id'], 'type' => 'server', 'external_id' => 'i-111', 'name' => 'web-1', 'status' => 'active', 'sync_mode' => 'api']);
        $this->assertSame('stopped', DB::table('resources')->where('provider_account_id', $account['id'])->where('external_id', 'i-222')->value('status'));
        $this->assertNotNull(DB::table('provider_accounts')->where('id', $account['id'])->value('last_synced_at'));
    }

    public function test_object_storage_sync_endpoint_imports_buckets_through_the_manager(): void
    {
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'B2', 'name' => 'Backblaze B2', 'type' => 'cloud'])->assertCreated()->json('data');
        $account = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Cuenta B2'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$account['id']}/integration", [
            'version' => $account['version'],
            'connector' => 's3',
            'connector_enabled' => true,
            'credentials' => ['access_key_id' => 'KEY123', 'secret_access_key' => 'appkey', 'region' => 'us-west-004', 'endpoint' => 'https://s3.us-west-004.test'],
        ])->assertOk();

        Http::fake(['s3.us-west-004.test/*' => Http::response(
            '<ListAllMyBucketsResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><Buckets>'
            .'<Bucket><Name>respaldos</Name></Bucket><Bucket><Name>media</Name></Bucket>'
            .'</Buckets></ListAllMyBucketsResult>',
            200, ['Content-Type' => 'application/xml'],
        )]);

        $this->postJson("/api/v1/admin/provider-accounts/{$account['id']}/sync")->assertOk();

        $this->assertSame(2, DB::table('resources')->where('provider_account_id', $account['id'])->where('type', 'storage')->count());
        $resourceId = DB::table('resources')->where('provider_account_id', $account['id'])->where('external_id', 'respaldos')->value('id');
        $this->assertNotNull($resourceId);
        $this->assertDatabaseHas('object_storage_buckets', ['resource_id' => $resourceId, 'bucket_name' => 'respaldos', 'region' => 'us-west-004']);
        $this->assertNotNull(DB::table('provider_accounts')->where('id', $account['id'])->value('last_synced_at'));
    }

    public function test_scheduled_job_syncs_enabled_resource_accounts_and_skips_disabled_and_registrar(): void
    {
        // Cuenta WHM activa: la sincroniza el job.
        $provider = $this->postJson('/api/v1/admin/providers', ['code' => 'WHM', 'name' => 'cPanel/WHM', 'type' => 'hosting'])->assertCreated()->json('data');
        $enabled = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Servidor principal'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$enabled['id']}/integration", [
            'version' => $enabled['version'],
            'connector' => 'whm',
            'connector_enabled' => true,
            'credentials' => ['host' => 'whm.example.com', 'username' => 'root', 'token' => 'WHM-TOKEN-XYZ'],
        ])->assertOk();

        // Segunda cuenta WHM con el conector DESACTIVADO: el job la salta (filtro connector_enabled).
        $disabled = $this->postJson("/api/v1/admin/providers/{$provider['id']}/accounts", ['label' => 'Servidor en pausa'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$disabled['id']}/integration", [
            'version' => $disabled['version'],
            'connector' => 'whm',
            'connector_enabled' => false,
            'credentials' => ['host' => 'whm2.example.com', 'username' => 'root', 'token' => 'WHM-TOKEN-OFF'],
        ])->assertOk();

        // Cuenta de registrador activa: NO va en RESOURCE_CONNECTORS (dominios tienen su propio job).
        $registrarProvider = $this->postJson('/api/v1/admin/providers', ['code' => 'NC', 'name' => 'Namecheap', 'type' => 'registrar'])->assertCreated()->json('data');
        $registrar = $this->postJson("/api/v1/admin/providers/{$registrarProvider['id']}/accounts", ['label' => 'Cuenta Namecheap'])->assertCreated()->json('data');
        $this->putJson("/api/v1/admin/provider-accounts/{$registrar['id']}/integration", [
            'version' => $registrar['version'],
            'connector' => 'simulated_registrar',
            'connector_enabled' => true,
        ])->assertOk();

        Http::fake([
            'whm.example.com:2087/*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'OK'], 'data' => ['acct' => [
                ['user' => 'cli1', 'domain' => 'uno.pe', 'suspended' => 0],
                ['user' => 'cli2', 'domain' => 'dos.pe', 'suspended' => 0],
            ]]]),
            // Si el job tocara por error la cuenta desactivada o el registrador, estas respuestas delatarían el fallo.
            'whm2.example.com:2087/*' => Http::response(['metadata' => ['result' => 0, 'reason' => 'no debió llamarse']], 500),
        ]);

        $totals = (new SyncProviderResources)->handle(app(ProviderIntegrationManager::class), app(CurrentOrganization::class));

        // Solo la cuenta WHM activa se sincronizó.
        $this->assertSame(1, $totals['accounts']);
        $this->assertSame(2, $totals['created']);
        $this->assertSame(0, $totals['failed']);

        $this->assertSame(2, DB::table('resources')->where('provider_account_id', $enabled['id'])->where('type', 'hosting_account')->count());
        $this->assertNotNull(DB::table('provider_accounts')->where('id', $enabled['id'])->value('last_synced_at'));

        // La cuenta desactivada y el registrador no se tocaron.
        $this->assertSame(0, DB::table('resources')->where('provider_account_id', $disabled['id'])->count());
        $this->assertNull(DB::table('provider_accounts')->where('id', $disabled['id'])->value('last_synced_at'));
        $this->assertSame(0, DB::table('resources')->where('provider_account_id', $registrar['id'])->count());
        $this->assertNull(DB::table('provider_accounts')->where('id', $registrar['id'])->value('last_synced_at'));
    }
}
