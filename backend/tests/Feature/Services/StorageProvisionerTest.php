<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Catalog\Models\StoragePlanSpec;
use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Support\StorageProvisioner;
use App\Modules\Vault\Models\Secret;
use App\Modules\Vault\Services\VaultService;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;

/** Gateway de almacenamiento en memoria: registra las llamadas, sin tocar un proveedor real. */
final class FakeObjectStorageGateway implements ObjectStorageGateway
{
    /** @var list<string> */
    public array $createdBuckets = [];

    /** @var list<string> */
    public array $createdKeys = [];

    /** @param list<string> $caps */
    public function __construct(private readonly array $caps, public bool $keyOk = true) {}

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
        $this->createdBuckets[] = $name;

        return ['ok' => true, 'external_id' => $name];
    }

    public function createScopedKey(string $bucket, string $label): array
    {
        $this->createdKeys[] = $bucket;

        return $this->keyOk ? ['ok' => true, 'key_id' => 'K005abc', 'secret' => 'SECRETO'] : ['ok' => false, 'error' => 'boom'];
    }

    public function bucketUsage(string $bucket): array
    {
        return ['ok' => false, 'error' => 'pending'];
    }
}

final class StorageProvisionerTest extends SalesFlowTestCase
{
    private function provisioner(?ObjectStorageGateway $gw): StorageProvisioner
    {
        return new StorageProvisioner(new FakeOrgGateways(objectStorage: $gw), app(VaultService::class), app(TaskService::class));
    }

    private function storageService(bool $withSpec = true, array $custom = []): Service
    {
        $org = (string) DB::table('products')->where('id', $this->hostingProduct)->value('organization_id');
        app(CurrentOrganization::class)->set($org);
        if ($withSpec) {
            $provider = (string) Str::uuid();
            DB::table('providers')->insert(['id' => $provider, 'organization_id' => $org, 'code' => 'b2-'.Str::lower(Str::random(6)), 'name' => 'Backblaze B2', 'type' => 'cloud']);
            StoragePlanSpec::create(['product_id' => $this->hostingProduct, 'quota_gb' => 100, 'egress_policy' => 'metered', 'provider_id' => $provider]);
        }
        $this->approvedOrder(null, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('product_id', $this->hostingProduct)->firstOrFail();
        if ($custom !== []) {
            $service->forceFill(['custom' => array_merge((array) $service->custom, $custom)])->save();
        }
        app(CurrentOrganization::class)->set((string) $service->organization_id);

        return $service->refresh();
    }

    public function test_creates_bucket_and_scoped_key_in_vault_with_one_time_link(): void
    {
        Bus::fake();
        $service = $this->storageService();
        $gw = new FakeObjectStorageGateway([ObjectStorageGateway::CAP_LIST, ObjectStorageGateway::CAP_CREATE, ObjectStorageGateway::CAP_CREATE_KEY]);

        $result = $this->provisioner($gw)->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('s3', $result['connector']);
        $this->assertStringStartsWith('nc-', (string) $result['external_id']);
        $this->assertCount(1, $gw->createdBuckets);
        $this->assertCount(1, $gw->createdKeys);

        $fresh = Service::query()->findOrFail($service->id);
        $this->assertSame($result['external_id'], $fresh->custom['storage_bucket']);
        $this->assertSame(100, $fresh->custom['storage_quota_gb']);
        $secretId = $fresh->custom['storage_vault_secret_id'];
        $this->assertNotEmpty($secretId);

        // Clave cifrada en la Bóveda, ligada al servicio; entregada por enlace de un uso; nunca en custom.
        $secret = Secret::query()->findOrFail($secretId);
        $this->assertSame('service', $secret->owner_type);
        $this->assertSame($service->id, $secret->owner_id);
        $this->assertArrayNotHasKey('storage_key', (array) $fresh->custom);
        $this->assertDatabaseHas('one_time_links', ['secret_id' => $secretId, 'purpose' => 'credential_delivery']);
    }

    public function test_bucket_created_but_assisted_task_when_key_capability_absent(): void
    {
        Bus::fake();
        $service = $this->storageService();
        $gw = new FakeObjectStorageGateway([ObjectStorageGateway::CAP_LIST, ObjectStorageGateway::CAP_CREATE]); // sin CREATE_KEY

        $result = $this->provisioner($gw)->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertCount(1, $gw->createdBuckets);
        $this->assertCount(0, $gw->createdKeys);
        $this->assertNull(Service::query()->findOrFail($service->id)->custom['storage_vault_secret_id']);
        $this->assertDatabaseHas('tasks', ['title' => "Emitir clave de almacenamiento para {$result['external_id']}"]);
    }

    public function test_manual_when_no_account_or_no_create_capability(): void
    {
        Bus::fake();
        // Ambas ramas devuelven manual SIN fijar custom.storage_bucket, así que el mismo
        // servicio sirve para las dos (no se activa la idempotencia).
        $service = $this->storageService();

        // Sin cuenta de almacenamiento propia → manual, no se llama al proveedor.
        $noAccount = $this->provisioner(null)->provision($service);
        $this->assertSame('succeeded', $noAccount['status']);
        $this->assertNull($noAccount['connector']);

        // Con cuenta pero sin capacidad de crear → manual.
        $gw = new FakeObjectStorageGateway([ObjectStorageGateway::CAP_LIST]);
        $manual = $this->provisioner($gw)->provision($service->refresh());
        $this->assertNull($manual['connector']);
        $this->assertCount(0, $gw->createdBuckets);
    }

    public function test_idempotent_when_bucket_already_recorded(): void
    {
        Bus::fake();
        $service = $this->storageService(true, ['storage_bucket' => 'nc-existing']);
        $gw = new FakeObjectStorageGateway([ObjectStorageGateway::CAP_LIST, ObjectStorageGateway::CAP_CREATE, ObjectStorageGateway::CAP_CREATE_KEY]);

        $result = $this->provisioner($gw)->provision($service);

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('nc-existing', $result['external_id']);
        $this->assertCount(0, $gw->createdBuckets);
    }

    public function test_fails_without_storage_spec(): void
    {
        Bus::fake();
        $service = $this->storageService(false);
        $gw = new FakeObjectStorageGateway([ObjectStorageGateway::CAP_LIST, ObjectStorageGateway::CAP_CREATE]);

        $this->assertSame('failed', $this->provisioner($gw)->provision($service)['status']);
        $this->assertCount(0, $gw->createdBuckets);
    }
}
