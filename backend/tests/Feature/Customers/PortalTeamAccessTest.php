<?php

declare(strict_types=1);

namespace Tests\Feature\Customers;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Identity\Mail\PortalLinkMail;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

final class PortalTeamAccessTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $brand;

    private string $customerA;

    private string $customerB;

    private string $adminContact;

    private string $otherContactB;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->makeUser(['admin'], mfa: true));
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', [
            'code' => 'marca-team', 'name' => 'Marca Team', 'portal_domain' => 'portal.team.test', 'default_legal_entity_id' => $entity,
        ])->assertCreated()->json('data.id');
        $this->customerA = $this->customer('Cliente A SAC', '20100070970');
        $this->customerB = $this->customer('Cliente B SAC', '20000000028');
        $this->adminContact = $this->contact($this->customerA, 'Admin A', 'admin@a.test', 'customer_admin');
        $this->otherContactB = $this->contact($this->customerB, 'Persona B', 'b@b.test', null);
        $this->adminUser = User::query()->findOrFail(Contact::query()->findOrFail($this->adminContact)->user_id);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->adminUser);
    }

    public function test_lists_only_own_customer_contacts_without_caching(): void
    {
        $this->contactAsStaff($this->customerA, 'Compañero', 'c@a.test', null);
        $res = $this->getJson('/api/v1/portal/contacts')->assertOk()->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $ids = array_column($res->json('data'), 'id');
        $this->assertCount(2, $ids);
        $this->assertNotContains($this->otherContactB, $ids);
    }

    public function test_grant_creates_user_assigns_role_and_sends_invitation(): void
    {
        $mate = $this->contactAsStaff($this->customerA, 'Compañero', 'c@a.test', null);
        Mail::fake();
        $this->postJson("/api/v1/portal/contacts/{$mate}/portal-access", ['role' => 'customer_user'])
            ->assertOk()->assertJsonPath('data.portal_role', 'customer_user');
        $this->assertNotNull(Contact::query()->findOrFail($mate)->user_id);
        Mail::assertQueued(PortalLinkMail::class);

        $this->patchJson("/api/v1/portal/contacts/{$mate}/portal-access", ['role' => 'customer_admin'])
            ->assertOk()->assertJsonPath('data.portal_role', 'customer_admin');
        $this->postJson("/api/v1/portal/contacts/{$mate}/portal-access", ['role' => 'customer_user'])->assertStatus(409);
        $this->postJson("/api/v1/portal/contacts/{$mate}/portal-invitation-link")->assertOk()->assertJsonStructure(['data' => ['link']]);
    }

    public function test_cannot_touch_contacts_of_another_customer(): void
    {
        $this->assertProblem($this->postJson("/api/v1/portal/contacts/{$this->otherContactB}/portal-access", ['role' => 'customer_user']), 404, 'not_found');
        $this->assertProblem($this->deleteJson("/api/v1/portal/contacts/{$this->otherContactB}/portal-access"), 404, 'not_found');
        $this->assertProblem($this->patchJson("/api/v1/portal/contacts/{$this->otherContactB}/portal-access", ['role' => 'customer_user']), 404, 'not_found');
        $this->assertProblem($this->postJson("/api/v1/portal/contacts/{$this->otherContactB}/portal-invitation-link"), 404, 'not_found');
        $this->assertNull(Contact::query()->findOrFail($this->otherContactB)->user_id);
    }

    public function test_rejects_non_customer_roles(): void
    {
        $mate = $this->contactAsStaff($this->customerA, 'Compañero', 'c@a.test', null);
        foreach (['admin', 'superadmin', 'support'] as $role) {
            $this->postJson("/api/v1/portal/contacts/{$mate}/portal-access", ['role' => $role])->assertStatus(422);
        }
        $this->assertNull(Contact::query()->findOrFail($mate)->user_id);
    }

    public function test_cannot_revoke_self(): void
    {
        $this->assertProblem($this->deleteJson("/api/v1/portal/contacts/{$this->adminContact}/portal-access"), 409, 'cannot_revoke_self');
        $this->assertSame('active', DB::table('users')->where('id', $this->adminUser->id)->value('status'));
    }

    public function test_revoke_disables_user_and_cuts_sessions(): void
    {
        $mate = $this->contactAsStaff($this->customerA, 'Compañero', 'c@a.test', 'customer_user');
        $userId = Contact::query()->findOrFail($mate)->user_id;
        $this->deleteJson("/api/v1/portal/contacts/{$mate}/portal-access")->assertOk()->assertJsonPath('data.portal_role', null);
        $this->assertNull(Contact::query()->findOrFail($mate)->user_id);
        $row = DB::table('users')->where('id', $userId)->first();
        $this->assertSame('disabled', $row->status);
        $this->assertNotNull($row->deleted_at);
    }

    private function customer(string $name, string $taxId): string
    {
        return $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $taxId,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
    }

    private function contact(string $customerId, string $name, string $email, ?string $role): string
    {
        return $this->postJson("/api/v1/admin/customers/{$customerId}/contacts", array_filter([
            'name' => $name, 'email' => $email, 'roles' => ['administrative'], 'portal_role' => $role,
        ]))->assertCreated()->json('data.id');
    }

    /** Crea un contacto estando autenticado como el admin del cliente (vía modelo, sin pasar por el panel). */
    private function contactAsStaff(string $customerId, string $name, string $email, ?string $role): string
    {
        $c = new Contact;
        $c->forceFill(['customer_id' => $customerId, 'name' => $name, 'email' => $email, 'roles' => ['administrative']])->save();
        if ($role !== null) {
            app(\App\Modules\Customers\Services\PortalAccessService::class)->grant($c, $role);
        }

        return $c->id;
    }
}
