<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Inventory\Services\StorageUsageService;
use App\Modules\Monitoring\Services\AlertService;
use App\Modules\Vault\Services\VaultService;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Conector de almacenamiento en memoria con uso y capacidades configurables; no toca ningún proveedor. */
final class UsageFakeGateway implements ObjectStorageGateway
{
    /** @param list<string> $caps */
    public function __construct(
        private array $caps,
        public bool $usageOk = true,
        public int $used = 0,
        public int $count = 0,
    ) {}

    public function capabilities(): array
    {
        return $this->caps;
    }

    public function listBuckets(): array
    {
        return ['ok' => true, 'buckets' => []];
    }

    public function createBucket(string $name, array $options = []): array
    {
        return ['ok' => true, 'external_id' => $name];
    }

    public function createScopedKey(string $bucket, string $label): array
    {
        return ['ok' => false, 'error' => 'n/a'];
    }

    public function bucketUsage(string $bucket): array
    {
        return $this->usageOk
            ? ['ok' => true, 'used_bytes' => $this->used, 'object_count' => $this->count]
            : ['ok' => false, 'error' => 'red caída'];
    }
}

/**
 * Medidor de uso del almacenamiento de objetos (historia 526, RN-INV-017): lee el
 * uso real de cada bucket y abre/resuelve UNA alerta de cuota, con tarea comercial
 * opcional. Falla cerrada ante errores del conector y salta las cuentas sin la
 * capacidad de medición. Con conector simulado: no toca ningún proveedor real.
 */
final class StorageUsageServiceTest extends IdentityTestCase
{
    private const GB = 1073741824;

    private string $org;

    private string $providerAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) DB::table('organizations')->value('id');

        $providerId = (string) Str::uuid();
        DB::table('providers')->insert(['id' => $providerId, 'organization_id' => $this->org, 'code' => 's3-demo', 'name' => 'Almacenamiento demo', 'type' => 'cloud', 'status' => 'active']);
        $this->providerAccount = (string) Str::uuid();
        DB::table('provider_accounts')->insert(['id' => $this->providerAccount, 'organization_id' => $this->org, 'provider_id' => $providerId, 'label' => 'Buckets demo', 'owner' => 'company', 'connector' => 's3', 'status' => 'active']);
    }

    /** Inserta un bucket (resource + detalle) y devuelve [resourceId, bucketName]. */
    private function bucket(string $name = 'respaldos', ?int $quotaBytes = null, int $usedBytes = 0): array
    {
        $resourceId = (string) Str::uuid();
        DB::table('resources')->insert([
            'id' => $resourceId, 'organization_id' => $this->org, 'type' => 'storage', 'name' => $name,
            'provider_account_id' => $this->providerAccount, 'external_id' => $name, 'status' => 'active', 'sync_mode' => 'api',
        ]);
        DB::table('object_storage_buckets')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'resource_id' => $resourceId,
            'bucket_name' => $name, 'quota_bytes' => $quotaBytes, 'used_bytes' => $usedBytes, 'object_count' => 0, 'version' => 1,
        ]);

        return [$resourceId, $name];
    }

    private function service(ObjectStorageGateway $gw): StorageUsageService
    {
        return new class(app(CurrentOrganization::class), app(VaultService::class), app(AlertService::class), app(TaskService::class), $gw) extends StorageUsageService
        {
            public function __construct(
                CurrentOrganization $org,
                VaultService $vault,
                AlertService $alerts,
                TaskService $tasks,
                private readonly ObjectStorageGateway $gw,
            ) {
                parent::__construct($org, $vault, $alerts, $tasks);
            }

            protected function connectorFor(string $providerAccountId): ObjectStorageGateway
            {
                return $this->gw;
            }
        };
    }

    public function test_raises_quota_alert_and_commercial_task_once(): void
    {
        [$resourceId] = $this->bucket(quotaBytes: 10 * self::GB);
        $gw = new UsageFakeGateway([ObjectStorageGateway::CAP_USAGE], used: 9 * self::GB, count: 42);

        $counts = $this->service($gw)->syncAll();

        $this->assertSame(1, $counts['raised']);
        $this->assertDatabaseHas('object_storage_buckets', ['resource_id' => $resourceId, 'used_bytes' => 9 * self::GB, 'object_count' => 42]);
        $this->assertSame(1, DB::table('alerts')->where('dedupe_key', "storage:quota:{$resourceId}")->where('type', 'plan_limit')->where('status', 'open')->count());
        $this->assertSame(1, DB::table('tasks')->where('source_type', 'alert')->count());

        // Segunda corrida: misma alerta (dedup), sin segunda tarea.
        $this->service($gw)->syncAll();
        $this->assertSame(1, DB::table('alerts')->where('dedupe_key', "storage:quota:{$resourceId}")->count());
        $this->assertSame(1, DB::table('tasks')->where('source_type', 'alert')->count());
    }

    public function test_resolves_alert_when_back_under_threshold(): void
    {
        [$resourceId] = $this->bucket(quotaBytes: 10 * self::GB);
        $this->service(new UsageFakeGateway([ObjectStorageGateway::CAP_USAGE], used: 10 * self::GB, count: 10))->syncAll();
        $this->assertSame('open', DB::table('alerts')->where('dedupe_key', "storage:quota:{$resourceId}")->value('status'));

        $counts = $this->service(new UsageFakeGateway([ObjectStorageGateway::CAP_USAGE], used: 1 * self::GB, count: 10))->syncAll();

        $this->assertSame(1, $counts['resolved']);
        $this->assertSame('resolved', DB::table('alerts')->where('dedupe_key', "storage:quota:{$resourceId}")->value('status'));
    }

    public function test_no_alert_without_known_quota(): void
    {
        [$resourceId] = $this->bucket(quotaBytes: null);
        $gw = new UsageFakeGateway([ObjectStorageGateway::CAP_USAGE], used: 500 * self::GB, count: 999);

        $this->service($gw)->syncAll();

        // Se mide igual, pero sin cuota conocida no se alerta.
        $this->assertDatabaseHas('object_storage_buckets', ['resource_id' => $resourceId, 'used_bytes' => 500 * self::GB]);
        $this->assertSame(0, DB::table('alerts')->where('dedupe_key', "storage:quota:{$resourceId}")->count());
    }

    public function test_fails_closed_on_connector_error(): void
    {
        [$resourceId] = $this->bucket(quotaBytes: 10 * self::GB, usedBytes: 2 * self::GB);
        $gw = new UsageFakeGateway([ObjectStorageGateway::CAP_USAGE], usageOk: false);

        $counts = $this->service($gw)->syncAll();

        $this->assertSame(0, $counts['buckets']);
        // No se toca el dato anterior ni se abre alerta por un fallo de red.
        $this->assertDatabaseHas('object_storage_buckets', ['resource_id' => $resourceId, 'used_bytes' => 2 * self::GB]);
        $this->assertNull(DB::table('object_storage_buckets')->where('resource_id', $resourceId)->value('usage_synced_at'));
        $this->assertSame(0, DB::table('alerts')->where('dedupe_key', "storage:quota:{$resourceId}")->count());
    }

    public function test_skips_accounts_without_usage_capability(): void
    {
        [$resourceId] = $this->bucket(quotaBytes: 10 * self::GB, usedBytes: 2 * self::GB);
        $gw = new UsageFakeGateway([ObjectStorageGateway::CAP_LIST], used: 9 * self::GB, count: 5);

        $counts = $this->service($gw)->syncAll();

        $this->assertSame(0, $counts['accounts']);
        $this->assertDatabaseHas('object_storage_buckets', ['resource_id' => $resourceId, 'used_bytes' => 2 * self::GB]);
        $this->assertNull(DB::table('object_storage_buckets')->where('resource_id', $resourceId)->value('usage_synced_at'));
    }
}
