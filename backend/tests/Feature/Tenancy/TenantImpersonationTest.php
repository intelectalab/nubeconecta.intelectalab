<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * "Entrar a ver el tenant" (tenancy.tenant.impersonate): vista de SOLO LECTURA
 * del panel de un inquilino por el superadmin de la operadora. Cruza de
 * organización, así que lo central es el aislamiento (ve los datos del
 * inquilino, no los del operador) y el bloqueo de escrituras.
 */
final class TenantImpersonationTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $superadmin;

    private string $tenantId;

    private string $operatorCustomerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superadmin = $this->makeUser(['superadmin'], mfa: true);
        $this->actingAs($this->superadmin);

        // Un inquilino con su propio admin (su organización no tiene clientes).
        $plan = $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'pro', 'name' => 'Pro', 'price_minor' => 24900, 'currency' => 'PEN',
            'max_staff_users' => 20, 'max_customers' => 1000, 'max_services' => 2000,
        ])->assertCreated()->json('data');
        $this->tenantId = $this->postJson('/api/v1/admin/tenancy/tenants', [
            'name' => 'Hosting B', 'slug' => 'hosting-b', 'saas_plan_id' => $plan['id'],
            'admin_name' => 'Admin B', 'admin_email' => 'adminb@hostingb.test',
        ])->assertCreated()->json('data.id');

        // Un cliente en la organización OPERADORA (para probar que NO se ve al impersonar).
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Op SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-op', 'name' => 'Marca Op', 'portal_domain' => 'portal.op.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->operatorCustomerId = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Operador SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand,
        ])->assertCreated()->json('data.id');
    }

    public function test_superadmin_enters_tenant_in_read_only_and_is_isolated(): void
    {
        // Antes de entrar: el operador ve su propio cliente.
        $this->getJson('/api/v1/admin/customers')->assertOk()->assertJsonFragment(['id' => $this->operatorCustomerId]);

        $start = $this->postJson("/api/v1/admin/tenancy/tenants/{$this->tenantId}/impersonation")->assertOk();
        $this->assertSame($this->tenantId, $start->json('data.organization_id'));

        // `me` refleja la organización del inquilino (menú del inquilino) + banner de la vista.
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.organization.id', $this->tenantId)
            ->assertJsonPath('data.organization.kind', 'tenant')
            ->assertJsonPath('data.tenant_impersonation.organization_id', $this->tenantId);

        // Aislamiento: durante la vista NO ve el cliente del operador (ve los del inquilino, que no tiene).
        $list = $this->getJson('/api/v1/admin/customers')->assertOk();
        $this->assertStringNotContainsString($this->operatorCustomerId, (string) json_encode($list->json('data')));

        // Solo lectura: cualquier escritura se rechaza.
        $this->assertProblem($this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'X SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20123456789', 'country' => 'PE', 'currency' => 'PEN',
        ]), 403, 'tenant_impersonation_read_only');

        // No puede gestionar la plataforma mientras ve a un inquilino (EnsureOperator).
        $this->assertProblem($this->getJson('/api/v1/admin/tenancy/tenants'), 403, 'forbidden');

        // Salir: vuelve al operador y a sus datos.
        $this->deleteJson('/api/v1/admin/tenancy/impersonation')->assertNoContent();
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.organization.kind', 'operator')
            ->assertJsonPath('data.tenant_impersonation', null);
        $this->getJson('/api/v1/admin/customers')->assertOk()->assertJsonFragment(['id' => $this->operatorCustomerId]);

        // Auditado al entrar y al salir.
        foreach (['tenant.impersonation_started', 'tenant.impersonation_ended'] as $action) {
            $this->assertSame(1, DB::table('audit_events')->where('action', $action)
                ->where('entity_id', $this->tenantId)->where('actor_id', $this->superadmin->id)->count(), $action);
        }
    }

    public function test_view_expires_after_the_window(): void
    {
        $this->postJson("/api/v1/admin/tenancy/tenants/{$this->tenantId}/impersonation")->assertOk();
        $this->travel(31)->minutes();
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.tenant_impersonation', null)
            ->assertJsonPath('data.organization.kind', 'operator');
        $this->travelBack();
    }

    public function test_entering_tenant_does_not_force_mfa_enrollment_for_superadmin_without_mfa(): void
    {
        // Superadmin SIN 2FA (break-glass: su organización no se la exige).
        $noMfa = $this->makeUser(['superadmin'], mfa: false);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($noMfa);

        // En el operador no se le fuerza el alta de 2FA.
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.mfa.enrollment_required', false);

        // Al entrar a ver un inquilino (cuya política exige 2FA al staff) NO se le fuerza
        // el alta, y un endpoint con gate de permisos responde (no 403 mfa_required): los
        // gates personales se evalúan contra la organización del propio superadmin.
        $this->postJson("/api/v1/admin/tenancy/tenants/{$this->tenantId}/impersonation")->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.mfa.enrollment_required', false)
            ->assertJsonPath('data.tenant_impersonation.organization_id', $this->tenantId);
        $this->getJson('/api/v1/admin/customers')->assertOk();
    }

    public function test_admin_cannot_enter_and_operator_cannot_be_impersonated(): void
    {
        // La organización operadora no es un inquilino: 404.
        $operatorId = (string) Organization::query()->where('is_operator', true)->value('id');
        $this->postJson("/api/v1/admin/tenancy/tenants/{$operatorId}/impersonation")->assertNotFound();

        // Un admin normal (no superadmin) no puede entrar: permiso denegado (admin tiene tenancy.* denegado).
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin);
        $this->assertProblem($this->postJson("/api/v1/admin/tenancy/tenants/{$this->tenantId}/impersonation"), 403, 'forbidden');
    }
}
