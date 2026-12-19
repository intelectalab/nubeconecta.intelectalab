<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * W2 — ciclo de vida de la suscripción SaaS (RN-TEN-008 y RN-TEN-009):
 * mora con gracia antes de suspender, y bloqueo blando 423 del inquilino suspendido.
 */
final class SubscriptionLifecycleTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $operatorSuperadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatorSuperadmin = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        // Un plan activo de la operadora: así TenantProvisioner crea la cuenta canónica
        // (tenant_accounts), fuente de verdad del ciclo de vida y del bloqueo 423 (W0).
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        SaasPlan::query()->create(['code' => 'base', 'name' => 'Base', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
    }

    // --- Fase del comando: mora → suspensión con gracia (RN-TEN-008/009) ---

    public function test_overdue_active_tenant_is_marked_past_due_not_suspended(): void
    {
        $tid = $this->overdueTenant('hosting-pd', 'pd@t.test');

        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();

        // La cuenta canónica pasa a mora; la organización NO se suspende (solo aviso).
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'past_due']);
        $this->assertDatabaseHas('organizations', ['id' => $tid, 'status' => 'active']);
        $this->assertDatabaseHas('tenant_lifecycle_events', ['to_status' => 'past_due']);
        $accountId = (string) DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->value('id');
        $this->assertNotNull(DB::table('tenant_accounts')->where('id', $accountId)->value('past_due_since'));
    }

    public function test_past_due_within_grace_is_not_suspended(): void
    {
        $tid = $this->overdueTenant('hosting-grace', 'grace@t.test');
        // Ya en mora, pero dentro de la gracia (hoy).
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)
            ->update(['status' => 'past_due', 'past_due_since' => now()]);

        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();

        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'past_due']);
        $this->assertDatabaseHas('organizations', ['id' => $tid, 'status' => 'active']);
    }

    public function test_past_due_beyond_grace_is_suspended(): void
    {
        $tid = $this->overdueTenant('hosting-susp', 'susp@t.test');
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)
            ->update(['status' => 'past_due', 'past_due_since' => now()->subDays(60)]);

        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();

        $this->assertDatabaseHas('organizations', ['id' => $tid, 'status' => 'suspended', 'saas_status' => 'suspended']);
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'suspended']);
        $accountId = (string) DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->value('id');
        $this->assertNotNull(DB::table('tenant_accounts')->where('id', $accountId)->value('suspended_at'));
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $accountId, 'from_status' => 'past_due', 'to_status' => 'suspended']);
    }

    public function test_grace_window_is_read_from_settings(): void
    {
        $tid = $this->overdueTenant('hosting-cfg', 'cfg@t.test');
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)
            ->update(['status' => 'past_due', 'past_due_since' => now()->subDays(5)]);

        // Con gracia de 10 días, 5 días de mora NO suspende.
        $this->setSetting('tenancy.past_due_grace_days', 10);
        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'past_due']);

        // Con gracia de 3 días, los mismos 5 días de mora SÍ suspenden.
        $this->setSetting('tenancy.past_due_grace_days', 3);
        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'suspended']);
    }

    public function test_operator_organization_is_never_touched(): void
    {
        $opId = (string) Organization::query()->where('is_operator', true)->value('id');
        DB::table('organizations')->where('id', $opId)->update(['saas_renewal_date' => now()->subDay()->toDateString()]);

        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();

        $this->assertDatabaseHas('organizations', ['id' => $opId, 'is_operator' => true, 'status' => 'active']);
    }

    // --- Bloqueo blando 423 del inquilino suspendido (RN-TEN-009) ---

    public function test_suspended_tenant_staff_gets_423_on_writes(): void
    {
        [$admin] = $this->provisionTenant('hosting-423', 'a423@t.test');
        $this->suspend($admin->organization_id);

        $this->actingAs($admin);
        // Escritura cualquiera del panel → 423 Locked (antes de permiso/validación).
        $this->postJson('/api/v1/admin/customers', [])->assertStatus(423)->assertJsonPath('code', 'tenant_suspended');
    }

    public function test_suspended_tenant_staff_can_still_read(): void
    {
        [$admin] = $this->provisionTenant('hosting-read', 'aread@t.test');
        $this->suspend($admin->organization_id);

        $this->actingAs($admin);
        // Las lecturas no se bloquean (no es 423).
        $this->assertNotSame(423, $this->getJson('/api/v1/admin/customers')->status());
    }

    public function test_suspended_tenant_staff_can_still_pay_and_open_support(): void
    {
        [$admin] = $this->provisionTenant('hosting-wl', 'awl@t.test');
        $this->suspend($admin->organization_id);

        $this->actingAs($admin);
        // Pagar la suscripción (lista blanca) no se bloquea con 423.
        $this->assertNotSame(423, $this->postJson('/api/v1/admin/my-subscription/pay', [])->status());
        // Abrir un ticket de soporte a NubeConecta (lista blanca) no se bloquea con 423.
        $this->assertNotSame(423, $this->postJson('/api/v1/admin/tenancy/my-support-tickets', [])->status());
    }

    public function test_operator_and_healthy_tenant_are_not_blocked(): void
    {
        // Operador: nunca bloqueado.
        $this->actingAs($this->operatorSuperadmin);
        $this->assertNotSame(423, $this->postJson('/api/v1/admin/customers', [])->status());

        // Inquilino sano (cuenta active): no bloqueado.
        [$healthy] = $this->provisionTenant('hosting-ok', 'ok@t.test');
        $this->actingAs($healthy);
        $this->assertNotSame(423, $this->postJson('/api/v1/admin/customers', [])->status());
    }

    /** Provisiona un inquilino vencido ayer con la cuenta canónica en 'active'. */
    private function overdueTenant(string $slug, string $email): string
    {
        [$admin] = $this->provisionTenant($slug, $email);
        $tid = $admin->organization_id;
        DB::table('organizations')->where('id', $tid)->update([
            'saas_renewal_date' => now()->subDay()->toDateString(), 'status' => 'active', 'saas_status' => 'active',
        ]);
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)
            ->update(['status' => 'active', 'activated_at' => now(), 'past_due_since' => null]);

        return $tid;
    }

    private function suspend(string $tid): void
    {
        DB::table('organizations')->where('id', $tid)->update(['status' => 'suspended', 'saas_status' => 'suspended']);
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)
            ->update(['status' => 'suspended', 'suspended_at' => now()]);
    }

    /** @return array{0: User, 1: string} */
    private function provisionTenant(string $slug, string $email): array
    {
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        $result = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug, 'admin_name' => 'Admin', 'admin_email' => $email,
        ]);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        return [$result['admin'], $result['temporary_password']];
    }
}
