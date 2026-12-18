<?php

declare(strict_types=1);

namespace Tests\Feature\Saas;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Módulo Saas (SAA) fase 1: CRUD manual de plataformas e instancias, aislamiento y permisos. */
final class SaasTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $org;

    private string $customer;

    private string $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs($this->makeUser(['admin'], mfa: true));
        $this->org = (string) DB::table('organizations')->value('id');
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Emisora Saas SAC', 'tax_id' => '20000000001', 'fiscal_address' => 'Av. Prueba 123, Lima'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'saa-a', 'name' => 'Saa A', 'portal_domain' => 'portal.saa-a.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/v1/admin/customers', ['type' => 'company', 'legal_name' => 'Colegio Uno SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand])->assertCreated()->json('data.id');
        $cat = (string) Str::uuid();
        DB::table('product_categories')->insert(['id' => $cat, 'organization_id' => $this->org, 'code' => 'moodle', 'name' => 'Moodle']);
        $product = (string) Str::uuid();
        DB::table('products')->insert(['id' => $product, 'organization_id' => $this->org, 'code' => 'MDL1', 'category_id' => $cat, 'name' => 'Moodle gestionado', 'billing_type' => 'recurring']);
        $this->service = (string) Str::uuid();
        DB::table('services')->insert(['id' => $this->service, 'organization_id' => $this->org, 'code' => 'SRV-MDL', 'customer_id' => $this->customer, 'brand_id' => $brand, 'product_id' => $product, 'label' => 'aula.colegio.pe']);
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    private function makeInstance(array $extra = []): array
    {
        return $this->postJson('/api/v1/admin/saas-instances', $extra + ['service_id' => $this->service, 'customer_id' => $this->customer, 'product_kind' => 'moodle', 'url' => 'https://aula.colegio.pe'])->assertCreated()->json('data');
    }

    public function test_operator_crud_for_platform_and_instance(): void
    {
        $p = $this->postJson('/api/v1/admin/saas-platforms', ['code' => 'moodle-1', 'name' => 'Moodle compartido', 'product_kind' => 'moodle', 'base_version' => '4.4'])->assertCreated()->json('data');
        $this->assertSame('active', $p['status']);
        $this->postJson('/api/v1/admin/saas-platforms', ['code' => 'moodle-1', 'name' => 'Dup', 'product_kind' => 'moodle'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/saas-platforms/{$p['id']}", ['version' => 1, 'name' => 'Moodle A'])->assertOk()->assertJsonPath('data.name', 'Moodle A')->assertJsonPath('data.version', 2);
        $this->patchJson("/api/v1/admin/saas-platforms/{$p['id']}", ['version' => 1, 'name' => 'x'])->assertStatus(409);

        $i = $this->makeInstance(['saas_platform_id' => $p['id'], 'users_limit' => 100, 'users_active' => 40, 'plugins' => [['name' => 'mod_x', 'version' => '1.0']]]);
        $this->assertSame('active', $i['status']);
        $this->getJson("/api/v1/admin/saas-platforms/{$p['id']}")->assertJsonPath('data.instances_count', 1);
        $this->patchJson("/api/v1/admin/saas-instances/{$i['id']}", ['version' => 1, 'users_active' => 150, 'status' => 'terminated'])->assertOk()->assertJsonPath('data.users_active', 150)->assertJsonPath('data.status', 'active');
        $this->getJson('/api/v1/admin/saas-instances/over-limit')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/admin/saas-platforms/{$p['id']}", ['version' => 2])->assertStatus(422);
        $this->deleteJson("/api/v1/admin/saas-instances/{$i['id']}", ['version' => 2])->assertNoContent();
        $this->deleteJson("/api/v1/admin/saas-platforms/{$p['id']}", ['version' => 2])->assertNoContent();
        $this->assertGreaterThan(0, DB::table('audit_events')->where('entity_type', 'saas_instance')->count());
    }

    public function test_other_organization_data_is_isolated(): void
    {
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra org saas', 'slug' => 'otra-saas-'.substr($other, 0, 6)]);
        $foreign = (string) Str::uuid();
        DB::table('saas_platforms')->insert(['id' => $foreign, 'organization_id' => $other, 'code' => 'x', 'name' => 'Ajena', 'product_kind' => 'moodle']);
        $this->getJson("/api/v1/admin/saas-platforms/{$foreign}")->assertNotFound();
        $this->assertCount(0, $this->getJson('/api/v1/admin/saas-platforms')->json('data'));
        $this->postJson('/api/v1/admin/saas-instances', ['saas_platform_id' => $foreign, 'service_id' => $this->service, 'customer_id' => $this->customer, 'product_kind' => 'moodle', 'url' => 'https://x.pe'])->assertStatus(422);
    }

    public function test_roles_without_permission_are_rejected(): void
    {
        // 'documentation' tiene saas.*.view (solo lectura): ve el catálogo pero no puede crear.
        $this->actAs($this->makeUser(['documentation'], mfa: true));
        $this->getJson('/api/v1/admin/saas-platforms')->assertOk();
        $this->postJson('/api/v1/admin/saas-platforms', ['code' => 'a', 'name' => 'A', 'product_kind' => 'moodle'])->assertForbidden();
    }
}
