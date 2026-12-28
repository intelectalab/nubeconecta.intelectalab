<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Modules\Services\Models\Service;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/**
 * Portal: el detalle del servicio muestra el consumo (último valor leído por API:
 * espacio usado y contratado). Solo del servicio del cliente de la sesión, sin
 * filtrar datos internos del nodo, y sujeto al interruptor portal.actions.usage_view.
 */
final class PortalServiceUsageTest extends SalesFlowTestCase
{
    /** Crea el servicio del cliente y le enlaza una cuenta de hosting con consumo de disco. */
    private function serviceWithHostingUsage(string $customerId, int $usedMb, int $quotaMb): Service
    {
        $this->approvedOrder($customerId, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('product_id', $this->hostingProduct)->where('customer_id', $customerId)->firstOrFail();

        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Nodo '.uniqid()])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => uniqid('n').'.nodo.test'])->assertCreated()->json('data.id');
        $accountId = $this->postJson('/api/v1/admin/hosting-accounts', [
            'hosting_node_id' => $node, 'username' => 'cpuser'.uniqid(), 'primary_domain' => 'sitio-'.uniqid().'.test',
            'service_id' => $service->id, 'customer_id' => $customerId, 'disk_quota_mb' => $quotaMb, 'disk_used_mb' => $usedMb,
        ])->assertCreated()->json('data.id');
        DB::table('hosting_accounts')->where('id', $accountId)->update(['last_synced_at' => now()]);

        return $service->refresh();
    }

    public function test_service_detail_shows_disk_usage_from_the_hosting_account(): void
    {
        $service = $this->serviceWithHostingUsage($this->rucCustomer, usedMb: 3072, quotaMb: 10240);
        $owner = $this->portalUser($this->rucCustomer, 'usage.owner@ex.test');

        $this->actAs($owner);
        $res = $this->getJson("/api/v1/portal/services/{$service->id}")->assertOk();

        $usage = collect($res->json('data.usage'))->keyBy('metric');
        $this->assertSame(3072.0, (float) $usage['disk_used']['value']);
        $this->assertSame('MB', $usage['disk_used']['unit']);
        $this->assertNotNull($usage['disk_used']['measured_at']);
        $this->assertSame(10240.0, (float) $usage['disk_quota']['value']);

        // No se filtran datos internos del nodo (usuario cPanel, hostname del nodo).
        $json = json_encode($res->json());
        $this->assertStringNotContainsString('cpuser', $json);
        $this->assertStringNotContainsString('.nodo.test', $json);
        $this->assertStringNotContainsString('hosting_node_id', $json);
    }

    public function test_service_detail_shows_object_storage_bucket_usage(): void
    {
        $gb = 1073741824;
        $this->approvedOrder($this->rucCustomer, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = Service::query()->where('product_id', $this->hostingProduct)->where('customer_id', $this->rucCustomer)->firstOrFail();
        $org = (string) $service->organization_id;
        DB::table('services')->where('id', $service->id)->update(['custom' => json_encode(['storage_bucket' => 'respaldos-cli'])]);
        $resourceId = (string) Str::uuid();
        DB::table('resources')->insert(['id' => $resourceId, 'organization_id' => $org, 'type' => 'storage', 'name' => 'respaldos-cli', 'external_id' => 'respaldos-cli', 'status' => 'active', 'sync_mode' => 'api']);
        DB::table('object_storage_buckets')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $org, 'resource_id' => $resourceId, 'bucket_name' => 'respaldos-cli',
            'quota_bytes' => 10 * $gb, 'used_bytes' => 5 * $gb, 'object_count' => 1234, 'usage_synced_at' => now(), 'version' => 1,
        ]);

        $owner = $this->portalUser($this->rucCustomer, 'usage.storage@ex.test');
        $this->actAs($owner);
        $usage = collect($this->getJson("/api/v1/portal/services/{$service->id}")->assertOk()->json('data.usage'))->keyBy('metric');

        $this->assertSame(5120.0, (float) $usage['storage_used']['value']); // 5 GB → 5120 MB
        $this->assertSame('MB', $usage['storage_used']['unit']);
        $this->assertSame(10240.0, (float) $usage['storage_quota']['value']);
        $this->assertSame(1234.0, (float) $usage['object_count']['value']);
        $this->assertSame('obj', $usage['object_count']['unit']);
    }

    public function test_usage_is_empty_when_the_switch_is_off(): void
    {
        $service = $this->serviceWithHostingUsage($this->rucCustomer, usedMb: 500, quotaMb: 1000);
        $owner = $this->portalUser($this->rucCustomer, 'usage.off@ex.test');
        $this->setSetting('portal.actions.usage_view.enabled', false);

        $this->actAs($owner);
        $this->getJson("/api/v1/portal/services/{$service->id}")->assertOk()->assertJsonCount(0, 'data.usage');
    }

    public function test_usage_of_another_customers_service_is_not_reachable(): void
    {
        $service = $this->serviceWithHostingUsage($this->rucCustomer, usedMb: 700, quotaMb: 2000);
        $intruder = $this->portalUser($this->dniCustomer, 'usage.intruder@ex.test');

        $this->actAs($intruder);
        // El servicio es de otro cliente → 404 (no expone su consumo ni su existencia).
        $this->assertProblem($this->getJson("/api/v1/portal/services/{$service->id}"), 404, 'not_found');
    }
}
