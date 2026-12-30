<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Domains\Models\TldRule;
use Database\Seeders\DatabaseSeeder;
use Tests\Feature\Identity\IdentityTestCase;

/** Operaciones de dominio (184-188 + renovación): portal, confirmación, revisión, RN-DOM. */
final class DomainOperationsTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;
    private User $customer;
    private string $customerId;
    private string $otherCustomerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);

        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Op SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-op', 'name' => 'Marca Op', 'portal_domain' => 'portal.op.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customerId = $this->makeCustomer($brand, '20100070970', 'Cliente Op SAC');
        $this->otherCustomerId = $this->makeCustomer($brand, '20131312955', 'Otro Cliente SAC');
        $contactId = $this->postJson("/api/v1/admin/customers/{$this->customerId}/contacts", [
            'name' => 'Contacto', 'email' => 'c@op.test', 'roles' => ['administrative'], 'portal_role' => 'customer_admin',
        ])->assertCreated()->json('data.id');
        $this->customer = User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id);

        // Regla de extensión que habilita operaciones del cliente sobre .com (RN-DOM-009).
        TldRule::query()->create([
            'tld' => 'com', 'rules_documented' => true, 'customer_operations_enabled' => true,
            'allows_contact_change' => true, 'allows_owner_change' => true, 'allows_transfer_out' => true,
        ]);
    }

    private function makeCustomer(string $brand, string $ruc, string $name): string
    {
        return $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $ruc,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand,
        ])->assertCreated()->json('data.id');
    }

    private function domain(array $overrides = []): Domain
    {
        $domain = Domain::query()->create(array_merge([
            'name' => 'ejemplo.com', 'tld' => 'com', 'customer_id' => $this->customerId,
            'holder' => 'company', 'status' => 'active', 'registered_at' => now()->subDays(400)->toDateString(),
        ], $overrides));
        $domain->contacts()->create(['role' => 'registrant', 'name' => 'Titular', 'email' => 'titular@op.test']);

        return $domain;
    }

    private function asCustomer(?User $user = null): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user ?? $this->customer);
    }

    private function customerUser(): User
    {
        $contactId = $this->postJson("/api/v1/admin/customers/{$this->customerId}/contacts", [
            'name' => 'Usuario', 'email' => 'u@op.test', 'roles' => ['technical'], 'portal_role' => 'customer_user',
        ])->assertCreated()->json('data.id');

        return User::query()->findOrFail(Contact::query()->findOrFail($contactId)->user_id);
    }

    private function request(string $domainId, array $body, string $key = 'k1'): \Illuminate\Testing\TestResponse
    {
        return $this->withHeader('Idempotency-Key', $key)->postJson("/api/v1/portal/domains/{$domainId}/operations", $body);
    }

    /**
     * Inyecta un token de confirmación conocido en la operación (el real viaja por correo
     * con afterCommit, que RefreshDatabase no confirma dentro del test). Permite ejercitar
     * el endpoint público de confirmación de forma determinista.
     */
    private function injectToken(DomainOperation $op): string
    {
        $raw = bin2hex(random_bytes(32));
        $op->forceFill(['confirmation_token_hash' => hash('sha256', $raw)])->save();

        return $raw;
    }

    public function test_portal_never_leaks_registrar_text_in_rejection_reason(): void
    {
        $domain = $this->domain();
        // Motivo crudo tal como lo deja un conector al rechazar: incluye el nombre del registrador.
        DomainOperation::query()->create([
            'domain_id' => $domain->id, 'customer_id' => $this->customerId, 'type' => 'renewal',
            'status' => 'rejected', 'rejection_reason' => 'Namecheap: domain is locked (code 525) at reg-host-01.internal',
        ]);

        $this->asCustomer();
        $body = $this->getJson('/api/v1/portal/domain-operations')->assertOk()->getContent();

        $this->assertStringNotContainsString('Namecheap', $body);
        $this->assertStringNotContainsString('internal', $body);
        $this->assertStringNotContainsString('525', $body);
        $this->assertStringContainsString('No se pudo completar la operaci', $body); // mensaje genérico seguro (JSON escapa la ó)
    }

    public function test_portal_transfer_out_requests_then_confirmation_moves_to_in_review(): void
    {
        $domain = $this->domain();
        $this->asCustomer();

        $this->request($domain->id, ['type' => 'transfer_out'])
            ->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.type', 'transfer_out');

        $op = DomainOperation::query()->firstOrFail();
        $this->assertNotNull($op->confirmation_token_hash, 'queda a la espera de confirmación por correo');
        $token = $this->injectToken($op);

        $this->postJson('/api/v1/public/domain-operations/confirm', ['token' => $token, 'decision' => 'confirm'])
            ->assertOk()->assertJsonPath('data.ok', true);

        $this->assertSame('in_review', $op->refresh()->status);
        $this->assertNotNull($op->email_confirmed_at);
        $this->assertNull($op->confirmation_token_hash, 'el token es de un solo uso');
    }

    public function test_contact_change_without_click_stays_requested(): void
    {
        $domain = $this->domain();
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'contact_change', 'contacts' => [['role' => 'admin', 'name' => 'X', 'email' => 'x@op.test']]])
            ->assertCreated()->assertJsonPath('data.status', 'requested');

        $this->assertSame('requested', DomainOperation::query()->firstOrFail()->status);
    }

    public function test_expired_link_cancels_on_confirm(): void
    {
        $domain = $this->domain();
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'transfer_out'])->assertCreated();
        $op = DomainOperation::query()->firstOrFail();
        $token = $this->injectToken($op);
        $op->forceFill(['confirmation_expires_at' => now()->subHour()])->save();

        $this->postJson('/api/v1/public/domain-operations/confirm', ['token' => $token, 'decision' => 'confirm'])->assertOk();
        $this->assertSame('cancelled', $op->refresh()->status);
    }

    public function test_transfer_out_within_60_days_is_422(): void
    {
        $domain = $this->domain(['registered_at' => now()->subDays(59)->toDateString()]);
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'transfer_out'])->assertStatus(422);
        $this->assertSame(0, DomainOperation::query()->count());
    }

    public function test_tld_without_rule_is_not_available(): void
    {
        $domain = $this->domain(['name' => 'ejemplo.xyz', 'tld' => 'xyz']);
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'transfer_out'])->assertStatus(422);
    }

    public function test_dns_change_switch_off_is_403(): void
    {
        $domain = $this->domain();
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'nameserver_change', 'nameservers' => ['ns1.a.com', 'ns2.a.com'], 'accept_impact_warning' => true])
            ->assertStatus(403);
    }

    public function test_customer_user_cannot_request(): void
    {
        $domain = $this->domain();
        $this->asCustomer($this->customerUser());
        $this->request($domain->id, ['type' => 'transfer_out'])->assertStatus(403);
    }

    public function test_other_customers_domain_is_404(): void
    {
        $domain = $this->domain(['customer_id' => $this->otherCustomerId]);
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'transfer_out'])->assertNotFound();
    }

    public function test_idempotency_same_key_creates_one_operation(): void
    {
        $domain = $this->domain();
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'transfer_out'], 'same-key')->assertCreated();
        $this->request($domain->id, ['type' => 'transfer_out'], 'same-key')->assertSuccessful();
        $this->assertSame(1, DomainOperation::query()->count());
    }

    public function test_renewal_request_creates_requested_with_task(): void
    {
        $domain = $this->domain(['service_id' => null]);
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'renewal'])->assertCreated()->assertJsonPath('data.status', 'requested');
        $op = DomainOperation::query()->firstOrFail();
        $this->assertSame('renewal', $op->type);
        $this->assertNotNull($op->task_id);
    }

    public function test_customer_admin_cannot_approve_and_staff_can(): void
    {
        $domain = $this->domain();
        $this->asCustomer();
        $this->request($domain->id, ['type' => 'transfer_out'])->assertCreated();
        $op = DomainOperation::query()->firstOrFail();
        $token = $this->injectToken($op);
        $this->postJson('/api/v1/public/domain-operations/confirm', ['token' => $token, 'decision' => 'confirm'])->assertOk();
        $this->assertSame('in_review', $op->refresh()->status);

        // El cliente no tiene domains.operation.approve.
        $this->postJson("/api/v1/admin/domain-operations/{$op->id}/approve")->assertStatus(403);

        // El staff sí aprueba: in_review → sent.
        $this->asUser($this->admin);
        $this->postJson("/api/v1/admin/domain-operations/{$op->id}/approve")->assertOk()->assertJsonPath('data.status', 'sent');
    }

    private function asUser(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }
}
