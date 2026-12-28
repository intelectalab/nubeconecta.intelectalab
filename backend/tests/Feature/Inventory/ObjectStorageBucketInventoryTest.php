<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Inventario de buckets de almacenamiento de objetos en el panel (historia 526): solo lectura, con aislamiento por organización y permiso. */
final class ObjectStorageBucketInventoryTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $this->org = (string) $this->admin->organization_id;
    }

    private function bucket(string $org, string $name, ?int $quota = null, int $used = 0): string
    {
        $resourceId = (string) Str::uuid();
        DB::table('resources')->insert([
            'id' => $resourceId, 'organization_id' => $org, 'type' => 'storage', 'name' => $name,
            'external_id' => $name, 'status' => 'active', 'sync_mode' => 'api',
        ]);
        DB::table('object_storage_buckets')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'resource_id' => $resourceId,
            'bucket_name' => $name, 'quota_bytes' => $quota, 'used_bytes' => $used, 'object_count' => 0, 'version' => 1,
        ]);

        return $resourceId;
    }

    public function test_lists_buckets_with_usage_percent_and_isolates_by_organization(): void
    {
        $this->bucket($this->org, 'respaldos', quota: 100, used: 90);
        // Bucket de otra organización: nunca debe aparecer.
        $otherOrg = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $otherOrg, 'name' => 'Otra', 'slug' => 'otra-'.Str::lower(Str::random(6)), 'kind' => 'tenant']);
        $this->bucket($otherOrg, 'ajeno');

        $data = $this->getJson('/api/v1/admin/object-storage-buckets')->assertOk()->json('data');

        $names = array_column($data, 'bucket_name');
        $this->assertContains('respaldos', $names);
        $this->assertNotContains('ajeno', $names);
        $row = collect($data)->firstWhere('bucket_name', 'respaldos');
        $this->assertSame(90, $row['usage_percent']);
        $this->assertSame('active', $row['resource']['status']);
    }

    public function test_show_returns_null_usage_percent_without_quota(): void
    {
        $resourceId = $this->bucket($this->org, 'sin-cuota', quota: null, used: 500);
        $bucketId = (string) DB::table('object_storage_buckets')->where('resource_id', $resourceId)->value('id');

        $this->getJson("/api/v1/admin/object-storage-buckets/{$bucketId}")
            ->assertOk()
            ->assertJsonPath('data.bucket_name', 'sin-cuota')
            ->assertJsonPath('data.usage_percent', null);
    }

    public function test_requires_permission(): void
    {
        $sales = $this->makeUser(['sales'], mfa: true);
        $this->actingAs($sales);
        $this->getJson('/api/v1/admin/object-storage-buckets')->assertForbidden();
    }
}
