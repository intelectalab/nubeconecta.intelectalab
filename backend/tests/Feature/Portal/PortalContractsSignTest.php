<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Portal del cliente: aceptar y firmar un contrato enviado (sent → signed_active). */
final class PortalContractsSignTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $brand;

    private string $orgId;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->orgId = $admin->organization_id;
        $this->actAs($admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Firma SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', [
            'code' => 'marca-firma', 'name' => 'Marca Firma', 'portal_domain' => 'firma.marca.test', 'default_legal_entity_id' => $entity,
        ])->assertCreated()->json('data.id');
    }

    public function test_customer_signs_own_sent_contract(): void
    {
        $a = $this->createCustomerWithPortalUser('Cliente A SAC', '20100070970', 'a@cliente.test');
        $id = $this->seedContract($a['id'], 'CTR-S-001', 'sent');
        $this->actAs($a['user']);

        $this->getJson("/api/v1/portal/contracts/{$id}")->assertOk()->assertJsonPath('data.can_sign', true);

        $res = $this->postJson("/api/v1/portal/contracts/{$id}/sign", ['version' => 1])->assertOk();
        $res->assertJsonPath('data.status', 'signed_active')->assertJsonPath('data.can_sign', false);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $row = DB::table('contracts')->where('id', $id)->first();
        $this->assertSame('signed_active', $row->status);
        $this->assertNotNull($row->signed_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'contract.signed', 'actor_id' => $a['user']->id]);
    }

    public function test_cannot_sign_another_customers_contract(): void
    {
        $a = $this->createCustomerWithPortalUser('Cliente A SAC', '20100070970', 'a@cliente.test');
        $b = $this->createCustomerWithPortalUser('Cliente B SAC', '20000000028', 'b@cliente.test');
        $idB = $this->seedContract($b['id'], 'CTR-S-B', 'sent');
        $this->actAs($a['user']);

        $this->assertProblem($this->postJson("/api/v1/portal/contracts/{$idB}/sign", ['version' => 1]), 404, 'not_found');
        $this->assertSame('sent', DB::table('contracts')->where('id', $idB)->value('status'));
    }

    public function test_cannot_sign_a_contract_not_in_sent_state(): void
    {
        $a = $this->createCustomerWithPortalUser('Cliente A SAC', '20100070970', 'a@cliente.test');
        $active = $this->seedContract($a['id'], 'CTR-S-ACT', 'signed_active');
        $expired = $this->seedContract($a['id'], 'CTR-S-EXP', 'expired');
        $this->actAs($a['user']);

        foreach ([$active, $expired] as $id) {
            $this->assertProblem($this->postJson("/api/v1/portal/contracts/{$id}/sign", ['version' => 1]), 409, 'contract_not_signable');
        }
        $this->assertSame('expired', DB::table('contracts')->where('id', $expired)->value('status'));
    }

    public function test_stale_version_is_rejected(): void
    {
        $a = $this->createCustomerWithPortalUser('Cliente A SAC', '20100070970', 'a@cliente.test');
        $id = $this->seedContract($a['id'], 'CTR-S-VER', 'sent');
        $this->actAs($a['user']);

        $res = $this->postJson("/api/v1/portal/contracts/{$id}/sign", ['version' => 99]);
        $this->assertContains($res->getStatusCode(), [409, 412]);
        $this->assertSame('sent', DB::table('contracts')->where('id', $id)->value('status'));
        $this->postJson("/api/v1/portal/contracts/{$id}/sign", [])->assertStatus(422);
    }

    private function seedContract(string $customerId, string $number, string $status): string
    {
        $id = (string) Str::uuid();
        DB::table('contracts')->insert([
            'id' => $id, 'organization_id' => $this->orgId, 'number' => $number, 'customer_id' => $customerId,
            'brand_id' => $this->brand, 'currency' => 'PEN', 'status' => $status, 'current_version' => 1, 'version' => 1,
            'starts_on' => now()->toDateString(), 'ends_on' => now()->addYear()->toDateString(),
            'sent_at' => now(), 'approved_at' => now(), 'signed_at' => $status === 'signed_active' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('contract_versions')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->orgId, 'contract_id' => $id, 'version_number' => 1,
            'kind' => 'original', 'body' => 'Contrato de prueba', 'variables_snapshot' => '{}', 'clause_ids' => '{}',
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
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

        return ['id' => $customerId, 'user' => User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id)];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }
}
