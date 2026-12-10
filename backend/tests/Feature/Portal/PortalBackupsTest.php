<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Portal del cliente: Respaldos (solo lectura) — políticas (qué se respalda) y
 * corridas (puntos de restauración), aislados por cliente y sin datos internos
 * de infraestructura (destino/ubicación/errores).
 */
final class PortalBackupsTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $orgId;

    private string $brand;

    private string $product;

    private string $resource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->orgId = $this->admin->organization_id;
        $this->actAs($this->admin);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Respaldos SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-bkp', 'name' => 'Marca Respaldos', 'portal_domain' => 'portal.bkp.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $category = $this->postJson('/api/v1/admin/product-categories', ['code' => 'hosting', 'name' => 'Hosting', 'kind' => 'shared_hosting'])->assertCreated()->json('data.id');
        $this->product = $this->postJson('/api/v1/admin/products', ['code' => 'HOST', 'category_id' => $category, 'brand_id' => $this->brand, 'name' => 'Hosting', 'billing_type' => 'recurring'])->assertCreated()->json('data.id');

        $this->resource = (string) Str::uuid();
        DB::table('resources')->insert(['id' => $this->resource, 'organization_id' => $this->orgId, 'type' => 'hosting_node', 'name' => 'Nodo 1', 'status' => 'active']);
    }

    public function test_portal_backups_are_scoped_to_the_customer_and_hide_internal_fields(): void
    {
        $a = $this->createCustomerWithPortalUser('Cliente A SAC', '20100070970', 'a@bkp.test');
        $b = $this->createCustomerWithPortalUser('Cliente B SAC', '20000000028', 'b@bkp.test');

        $svcA = $this->seedService($a['id'], 'SVC-A');
        $svcB = $this->seedService($b['id'], 'SVC-B');

        // Políticas + corridas de cada cliente (creadas por el admin con datos internos).
        $polA = $this->createPolicy($svcA, 'Respaldo A', 's3://privado/cliente-a');
        $polB = $this->createPolicy($svcB, 'Respaldo B', 's3://privado/cliente-b');
        $this->createRun($polA, 's3://privado/cliente-a/run-1', 1048576);
        $this->createRun($polB, 's3://privado/cliente-b/run-1', 2097152);

        // El cliente A solo ve lo suyo.
        $this->actAs($a['user']);

        $policies = $this->getJson('/api/v1/portal/backup-policies')->assertOk();
        $this->assertSame([$polA], array_column($policies->json('data'), 'id'));
        $policyJson = json_encode($policies->json());
        $this->assertStringNotContainsString('Respaldo B', $policyJson);
        $this->assertStringNotContainsString('s3://privado', $policyJson);                 // destino interno oculto
        $this->assertStringNotContainsString('responsible_user_id', $policyJson);          // responsable interno oculto
        $this->assertSame('daily', $policies->json('data.0.frequency'));
        $this->assertSame('succeeded', $policies->json('data.0.last_run.status'));

        $runs = $this->getJson('/api/v1/portal/backup-runs')->assertOk();
        $this->assertCount(1, $runs->json('data'));
        $runJson = json_encode($runs->json());
        $this->assertStringNotContainsString('s3://privado', $runJson);                    // ubicación interna oculta
        $this->assertStringNotContainsString('external_id', $runJson);
        $this->assertSame($svcA, $runs->json('data.0.service.id'));
        $this->assertSame(1048576, $runs->json('data.0.size_bytes'));

        // Filtro por servicio ajeno → vacío (no filtra datos de otro cliente).
        $this->getJson("/api/v1/portal/backup-runs?service_id={$svcB}")->assertOk()->assertJsonCount(0, 'data');
    }

    private function seedService(string $customerId, string $code): string
    {
        $id = (string) Str::uuid();
        DB::table('services')->insert([
            'id' => $id, 'organization_id' => $this->orgId, 'code' => $code, 'customer_id' => $customerId,
            'brand_id' => $this->brand, 'product_id' => $this->product, 'label' => $code.' · Hosting',
            'status' => 'active', 'activated_at' => now(), 'custom' => '{}', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function createPolicy(string $serviceId, string $name, string $destination): string
    {
        return $this->postJson('/api/v1/admin/backup-policies', [
            'resource_id' => $this->resource, 'service_id' => $serviceId, 'name' => $name,
            'frequency' => 'daily', 'retention_days' => 14, 'responsibility' => 'company', 'destination' => $destination,
        ])->assertCreated()->json('data.id');
    }

    private function createRun(string $policyId, string $location, int $size): void
    {
        $this->postJson('/api/v1/admin/backup-runs', [
            'backup_policy_id' => $policyId, 'status' => 'succeeded',
            'started_at' => now()->subHour()->toIso8601String(), 'finished_at' => now()->subMinutes(50)->toIso8601String(),
            'size_bytes' => $size, 'location' => $location,
        ])->assertCreated();
    }

    /** @return array{id: string, user: User} */
    private function createCustomerWithPortalUser(string $name, string $taxId, string $email): array
    {
        $customerId = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $taxId,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');

        $contactId = $this->postJson("/api/v1/admin/customers/{$customerId}/contacts", [
            'name' => 'Contacto', 'email' => $email, 'roles' => ['administrative'], 'portal_role' => 'customer_admin',
        ])->assertCreated()->json('data.id');

        $user = User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id);

        return ['id' => $customerId, 'user' => $user];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }
}
