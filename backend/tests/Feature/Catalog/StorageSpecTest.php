<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Ciclo de vida de la ficha de plan de almacenamiento de objetos (historia 526, RN-INV-016/017). */
final class StorageSpecTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $product;

    private string $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $category = $this->postJson('/api/v1/admin/product-categories', [
            'code' => 'storage-spec', 'name' => 'Almacenamiento', 'kind' => 'custom',
        ])->assertCreated()->json('data.id');
        $this->product = $this->postJson('/api/v1/admin/products', [
            'code' => 'STG-SPEC', 'category_id' => $category, 'name' => 'Almacenamiento ficha', 'billing_type' => 'recurring',
        ])->assertCreated()->json('data.id');
        $this->provider = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $this->provider, 'organization_id' => $this->admin->organization_id,
            'code' => 'storage-test', 'name' => 'Proveedor de almacenamiento', 'type' => 'cloud',
        ]);
    }

    private function validPayload(): array
    {
        return [
            'quota_gb' => 500, 'max_objects' => 1000000, 'egress_policy' => 'free_up_to_storage',
            'egress_included_gb' => 500, 'immutable_days' => 30, 'min_storage_days' => 90,
            'region' => 'us-west-004', 'provider_id' => $this->provider, 'provider_plan_ref' => 'b2-500',
        ];
    }

    public function test_it_creates_reads_updates_and_removes_a_storage_spec(): void
    {
        $path = "/api/v1/admin/products/{$this->product}/storage-spec";
        $spec = $this->putJson($path, $this->validPayload())->assertCreated()
            ->assertJsonPath('data.quota_gb', 500)
            ->assertJsonPath('data.egress_policy', 'free_up_to_storage')
            ->assertJsonPath('data.min_storage_days', 90)
            ->assertJsonPath('data.version', 1)->json('data');
        $this->getJson($path)->assertOk()->assertJsonPath('data.id', $spec['id'])->assertJsonPath('data.quota_gb', 500);
        $this->putJson($path, ['version' => 1, 'quota_gb' => 1000])
            ->assertOk()->assertJsonPath('data.quota_gb', 1000)->assertJsonPath('data.version', 2);
        $this->assertProblem($this->putJson($path, ['version' => 1, 'quota_gb' => 2000]), 409, 'version_conflict');
        $this->deleteJson($path)->assertNoContent();
        $this->assertDatabaseMissing('storage_plan_specs', ['id' => $spec['id']]);
    }

    public function test_it_defaults_egress_policy_and_validates_fields_and_provider_scope(): void
    {
        $path = "/api/v1/admin/products/{$this->product}/storage-spec";
        // Sin egress_policy toma el valor por defecto 'metered'.
        $this->putJson($path, ['quota_gb' => 100, 'provider_id' => $this->provider])
            ->assertCreated()->assertJsonPath('data.egress_policy', 'metered');
        $this->deleteJson($path)->assertNoContent();

        $this->assertProblem($this->putJson($path, []), 422, 'validation_failed');
        $bad = $this->validPayload();
        $bad['egress_policy'] = 'gratis';
        $this->assertProblem($this->putJson($path, $bad), 422, 'validation_failed');
        $other = $this->validPayload();
        $other['provider_id'] = (string) Str::uuid();
        $this->assertProblem($this->putJson($path, $other), 422, 'validation_failed');
        $zero = $this->validPayload();
        $zero['quota_gb'] = 0;
        $this->assertProblem($this->putJson($path, $zero), 422, 'validation_failed');
    }
}
