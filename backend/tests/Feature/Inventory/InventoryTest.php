<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

final class InventoryTest extends IdentityTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    public function test_resource_creation_cost_pair_and_api_status_rules(): void
    {
        $this->postJson('/api/v1/admin/resources', ['type' => 'server', 'name' => 'srv-1'])
            ->assertCreated()->assertJsonPath('data.status', 'active')->assertJsonPath('data.sync_mode', 'manual');
        $this->assertProblem($this->postJson('/api/v1/admin/resources', ['type' => 'server', 'name' => 'srv-2', 'cost_minor' => 1200]), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/resources', ['type' => 'server', 'name' => 'srv-3', 'status' => 'not_found']), 422, 'validation_failed');
    }

    public function test_server_uniqueness_and_hosting_node_own_vps_requires_server(): void
    {
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'server', 'name' => 'Compute'])->assertCreated()->json('data.id');
        $server = $this->postJson('/api/v1/admin/servers', ['resource_id' => $resource, 'hostname' => 'compute.example.test'])->assertCreated()->json('data.id');
        $this->assertProblem($this->postJson('/api/v1/admin/servers', ['resource_id' => $resource, 'hostname' => 'duplicate.example.test']), 422, 'validation_failed');

        $nodeResource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'WHM Node'])->assertCreated()->json('data.id');
        $this->assertProblem($this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeResource, 'kind' => 'own_vps', 'hostname' => 'node.example.test']), 422, 'validation_failed');
        $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeResource, 'kind' => 'own_vps', 'server_id' => $server, 'hostname' => 'node.example.test'])->assertCreated();
    }

    public function test_hosting_account_username_is_unique_per_node_and_version_is_guarded(): void
    {
        $nodeResource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Reseller'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeResource, 'kind' => 'reseller', 'hostname' => 'node.example.test'])->assertCreated()->json('data.id');
        $payload = ['hosting_node_id' => $node, 'username' => 'client1', 'primary_domain' => 'client1.example.test'];
        $id = $this->postJson('/api/v1/admin/hosting-accounts', $payload)->assertCreated()->json('data.id');
        $this->assertProblem($this->postJson('/api/v1/admin/hosting-accounts', $payload), 422, 'validation_failed');
        $this->patchJson("/api/v1/admin/hosting-accounts/{$id}", ['version' => 1, 'primary_domain' => 'updated.example.test'])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertProblem($this->patchJson("/api/v1/admin/hosting-accounts/{$id}", ['version' => 1, 'primary_domain' => 'stale.example.test']), 409, 'version_conflict');
    }

    public function test_hosting_node_exposes_derived_capacity_and_clients(): void
    {
        $chain = $this->catalogChain();
        $nodeRes = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Cap Node'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeRes, 'kind' => 'reseller', 'hostname' => 'cap.example.test', 'disk_quota_mb' => 1000, 'disk_used_mb' => 850, 'accounts_limit' => 100, 'accounts_used' => 70])->assertCreated()->json('data.id');

        $other = $this->makeCustomer($chain['brand'], 'Cliente B');
        foreach ([[$chain['customer'], 'a1'], [$chain['customer'], 'a2'], [$other, 'b1']] as [$cust, $user]) {
            $this->postJson('/api/v1/admin/hosting-accounts', ['hosting_node_id' => $node, 'username' => $user, 'primary_domain' => "$user.example.test", 'customer_id' => $cust])->assertCreated();
        }

        $cap = $this->getJson("/api/v1/admin/hosting-nodes/{$node}")->assertOk()->json('data');
        $this->assertEquals(85, $cap['capacity']['disk_percent']);
        $this->assertEquals(70, $cap['capacity']['accounts_percent']);
        $this->assertEquals(85, $cap['capacity']['usage_percent']); // el cuello de botella (disco)
        $this->assertEquals(150, $cap['capacity']['disk_available_mb']);
        $this->assertEquals(30, $cap['capacity']['accounts_available']);
        $this->assertEquals(85, $cap['capacity']['threshold_level']);
        $this->assertFalse($cap['capacity']['over_critical']);
        $this->assertEquals(2, $cap['clients_count']); // dos clientes distintos, tres cuentas
    }

    public function test_node_over_critical_when_usage_reaches_top_threshold(): void
    {
        $nodeRes = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Full Node'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeRes, 'kind' => 'reseller', 'hostname' => 'full.example.test', 'disk_quota_mb' => 1000, 'disk_used_mb' => 960])->assertCreated()->json('data.id');

        $cap = $this->getJson("/api/v1/admin/hosting-nodes/{$node}")->assertOk()->json('data.capacity');
        $this->assertEquals(96, $cap['disk_percent']);
        $this->assertNull($cap['accounts_percent']); // sin límite de cuentas
        $this->assertEquals(95, $cap['threshold_level']);
        $this->assertTrue($cap['over_critical']);
    }

    public function test_node_threshold_override_wins_over_global_setting(): void
    {
        $nodeRes = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Override Node'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeRes, 'kind' => 'reseller', 'hostname' => 'ov.example.test', 'disk_quota_mb' => 1000, 'disk_used_mb' => 600, 'capacity_thresholds' => [50, 75, 90]])->assertCreated()->json('data.id');

        $cap = $this->getJson("/api/v1/admin/hosting-nodes/{$node}")->assertOk()->json('data.capacity');
        $this->assertEquals([50, 75, 90], $cap['thresholds']);
        $this->assertEquals(50, $cap['threshold_level']);
        $this->assertFalse($cap['over_critical']);
    }

    public function test_node_uses_global_threshold_setting_without_override(): void
    {
        $this->setSetting('inventory.capacity_thresholds', [60, 80, 99]);
        $nodeRes = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Global Node'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeRes, 'kind' => 'reseller', 'hostname' => 'gl.example.test', 'disk_quota_mb' => 1000, 'disk_used_mb' => 850])->assertCreated()->json('data.id');

        $cap = $this->getJson("/api/v1/admin/hosting-nodes/{$node}")->assertOk()->json('data.capacity');
        $this->assertEquals([60, 80, 99], $cap['thresholds']);
        $this->assertEquals(80, $cap['threshold_level']);
    }

    public function test_hosting_accounts_unregistered_filter_and_flag(): void
    {
        $chain = $this->catalogChain();
        $nodeRes = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'Acc Node'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $nodeRes, 'kind' => 'reseller', 'hostname' => 'acc.example.test'])->assertCreated()->json('data.id');
        $registered = $this->postJson('/api/v1/admin/hosting-accounts', ['hosting_node_id' => $node, 'username' => 'reg', 'primary_domain' => 'reg.example.test', 'customer_id' => $chain['customer'], 'service_id' => $chain['service']])->assertCreated()->assertJsonPath('data.is_unregistered', false)->json('data.id');
        $orphan = $this->postJson('/api/v1/admin/hosting-accounts', ['hosting_node_id' => $node, 'username' => 'orphan', 'primary_domain' => 'orphan.example.test'])->assertCreated()->assertJsonPath('data.is_unregistered', true)->json('data.id');

        $onlyOrphan = $this->getJson('/api/v1/admin/hosting-accounts?filter[unregistered]=1')->assertOk();
        $onlyOrphan->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $orphan);
        $onlyReg = $this->getJson('/api/v1/admin/hosting-accounts?filter[unregistered]=0')->assertOk();
        $onlyReg->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $registered);
    }

    public function test_recommend_orders_by_free_capacity_and_excludes_full_or_closed_nodes(): void
    {
        // roomy: 90 cuentas libres; tight: 20 libres; full: 96% (sobre crítico); closed: no acepta nuevas.
        $roomy = $this->makeNode('roomy', ['disk_quota_mb' => 1000, 'disk_used_mb' => 100, 'accounts_limit' => 100, 'accounts_used' => 10]);
        $tight = $this->makeNode('tight', ['disk_quota_mb' => 1000, 'disk_used_mb' => 500, 'accounts_limit' => 100, 'accounts_used' => 80]);
        $this->makeNode('full', ['disk_quota_mb' => 1000, 'disk_used_mb' => 960, 'accounts_limit' => 100, 'accounts_used' => 10]);
        $this->makeNode('closed', ['disk_quota_mb' => 1000, 'disk_used_mb' => 100, 'accounts_limit' => 100, 'accounts_used' => 5, 'accepts_new_accounts' => false]);

        $data = $this->getJson('/api/v1/admin/hosting-nodes/recommend')->assertOk()->json('data');
        $ids = array_column($data, 'id');
        $this->assertSame([$roomy, $tight], $ids); // full y closed excluidos; roomy primero (más libre)
    }

    public function test_recommend_respects_kind_filter_and_limit(): void
    {
        $reseller = $this->makeNode('res', ['accounts_limit' => 100, 'accounts_used' => 5]);
        $this->makeNode('vps', ['kind' => 'own_vps', 'accounts_limit' => 100, 'accounts_used' => 5]);

        $data = $this->getJson('/api/v1/admin/hosting-nodes/recommend?filter[kind]=reseller&limit=5')->assertOk()->json('data');
        $this->assertSame([$reseller], array_column($data, 'id'));
    }

    public function test_recommend_requires_view_permission(): void
    {
        $this->actingAs($this->makeUser(['sales'], mfa: true));
        $this->assertProblem($this->getJson('/api/v1/admin/hosting-nodes/recommend'), 403, 'forbidden');
    }

    public function test_resource_isolation_and_inventory_permissions(): void
    {
        $foreignOrg = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $foreignOrg, 'name' => 'Otra org', 'slug' => 'otra-'.Str::lower(Str::random(8))]);
        $foreignResource = (string) Str::uuid(); $now = now();
        DB::table('resources')->insert(['id' => $foreignResource, 'organization_id' => $foreignOrg, 'type' => 'server', 'name' => 'Ajeno', 'status' => 'active', 'specs' => '{}', 'sync_mode' => 'manual', 'custom' => '{}', 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->getJson("/api/v1/admin/resources/{$foreignResource}")->assertNotFound();

        $this->actingAs($this->makeUser(['sales'], mfa: true));
        $this->assertProblem($this->postJson('/api/v1/admin/resources', ['type' => 'server', 'name' => 'No access']), 403, 'forbidden');
    }

    /** Marca + categoría + producto + cliente + servicio (inserts crudos mínimos) en la organización del admin. @return array{brand: string, customer: string, service: string} */
    private function catalogChain(): array
    {
        $org = (string) $this->admin->organization_id; $now = now();
        $brand = $this->makeBrand();
        $cat = (string) Str::uuid();
        DB::table('product_categories')->insert(['id' => $cat, 'organization_id' => $org, 'code' => 'CAT'.Str::upper(Str::random(4)), 'name' => 'Hosting', 'created_at' => $now, 'updated_at' => $now]);
        $product = (string) Str::uuid();
        DB::table('products')->insert(['id' => $product, 'organization_id' => $org, 'category_id' => $cat, 'code' => 'PRD'.Str::upper(Str::random(4)), 'name' => 'Plan', 'billing_type' => 'recurring', 'created_at' => $now, 'updated_at' => $now]);
        $customer = $this->makeCustomer($brand);
        $service = (string) Str::uuid();
        DB::table('services')->insert(['id' => $service, 'organization_id' => $org, 'code' => 'SRV'.Str::upper(Str::random(4)), 'customer_id' => $customer, 'brand_id' => $brand, 'product_id' => $product, 'label' => 'Servicio', 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now]);

        return ['brand' => $brand, 'customer' => $customer, 'service' => $service];
    }

    /** Crea un nodo de hosting vía API (con servidor si es own_vps) y devuelve su id. @param array<string, mixed> $attrs */
    private function makeNode(string $name, array $attrs = []): string
    {
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => "Node $name"])->assertCreated()->json('data.id');
        $payload = array_merge(['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => "$name.example.test"], $attrs);
        if (($payload['kind'] ?? 'reseller') === 'own_vps' && ! isset($payload['server_id'])) {
            $serverRes = $this->postJson('/api/v1/admin/resources', ['type' => 'server', 'name' => "Srv $name"])->assertCreated()->json('data.id');
            $payload['server_id'] = $this->postJson('/api/v1/admin/servers', ['resource_id' => $serverRes, 'hostname' => "$name-srv.example.test"])->assertCreated()->json('data.id');
        }

        return $this->postJson('/api/v1/admin/hosting-nodes', $payload)->assertCreated()->json('data.id');
    }

    private function makeBrand(): string
    {
        $org = (string) $this->admin->organization_id; $now = now();
        $legal = (string) Str::uuid();
        DB::table('legal_entities')->insert(['id' => $legal, 'organization_id' => $org, 'legal_name' => 'Entidad '.Str::random(5), 'tax_id' => (string) random_int(20000000000, 20999999999), 'created_at' => $now, 'updated_at' => $now]);
        $brand = (string) Str::uuid();
        DB::table('brands')->insert(['id' => $brand, 'organization_id' => $org, 'code' => 'BR'.Str::upper(Str::random(4)), 'name' => 'Marca', 'default_legal_entity_id' => $legal, 'created_at' => $now, 'updated_at' => $now]);

        return $brand;
    }

    private function makeCustomer(string $brand, ?string $name = null): string
    {
        $org = (string) $this->admin->organization_id; $now = now(); $id = (string) Str::uuid(); $n = $name ?? 'Cliente '.Str::random(5);
        DB::table('customers')->insert(['id' => $id, 'organization_id' => $org, 'code' => 'CLI'.Str::upper(Str::random(5)), 'type' => 'company', 'legal_name' => $n, 'normalized_name' => Str::lower($n), 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand, 'created_at' => $now, 'updated_at' => $now]);

        return $id;
    }
}
