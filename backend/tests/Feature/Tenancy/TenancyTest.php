<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Mail\PanelInvitationMail;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\Totp;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\PlanLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Multitenancy Fase 1 — módulo Tenancy (gestión por el operador).
 */
final class TenancyTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $operatorSuperadmin;

    protected function setUp(): void
    {
        parent::setUp();
        // La organización por defecto es la operadora (IdentitySeeder la marca).
        $this->operatorSuperadmin = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
    }

    public function test_operator_creates_a_plan_and_a_tenant_with_its_own_admin(): void
    {
        $this->actingAs($this->operatorSuperadmin);
        Mail::fake();

        $plan = $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'pro', 'name' => 'Pro', 'price_minor' => 24900, 'currency' => 'PEN',
            'max_staff_users' => 20, 'max_customers' => 1000, 'max_services' => 2000,
        ])->assertCreated()->json('data');

        $res = $this->postJson('/api/v1/admin/tenancy/tenants', [
            'name' => 'Hosting B', 'slug' => 'hosting-b', 'saas_plan_id' => $plan['id'],
            'admin_name' => 'Admin B', 'admin_email' => 'adminb@hostingb.test',
        ])->assertCreated();

        $tenantId = $res->json('data.id');
        $adminId = $res->json('meta.admin.id');

        $this->assertNotEmpty($res->json('meta.temporary_password'));
        // El alta por el operador también envía la invitación al panel al nuevo admin.
        Mail::assertQueued(PanelInvitationMail::class, fn (PanelInvitationMail $m) => $m->hasTo('adminb@hostingb.test'));
        $this->assertDatabaseHas('organizations', ['id' => $tenantId, 'is_operator' => false, 'saas_plan_id' => $plan['id'], 'saas_status' => 'trial']);
        // Convergencia W0: el alta manual también crea la cuenta canónica (tenant_accounts).
        $operatorId = (string) Organization::query()->where('is_operator', true)->value('id');
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tenantId, 'organization_id' => $operatorId, 'saas_plan_id' => $plan['id'], 'status' => 'trial']);
        $this->assertDatabaseHas('users', ['id' => $adminId, 'organization_id' => $tenantId, 'type' => 'staff']);
        // El inquilino tiene sus propios roles de sistema sembrados.
        $this->assertDatabaseHas('roles', ['organization_id' => $tenantId, 'code' => 'admin', 'is_system' => true]);
        $this->assertDatabaseHas('roles', ['organization_id' => $tenantId, 'code' => 'superadmin', 'is_system' => true]);
    }

    public function test_plan_features_are_saved_validated_and_returned(): void
    {
        $this->actingAs($this->operatorSuperadmin);

        // Crea un plan con funciones del catálogo: se guardan y el recurso las devuelve.
        $plan = $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'full', 'name' => 'Full', 'price_minor' => 49900, 'currency' => 'PEN',
            'features' => ['site_templates', 'vault', 'kpi_dashboard'],
        ])->assertCreated()->json('data');
        $this->assertEqualsCanonicalizing(['site_templates', 'vault', 'kpi_dashboard'], $plan['features']);

        // Una función fuera del catálogo oficial se rechaza.
        $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'bad', 'name' => 'Bad', 'price_minor' => 100, 'currency' => 'PEN',
            'features' => ['site_templates', 'inventado'],
        ])->assertStatus(422);

        // Editar reemplaza el conjunto de funciones.
        $this->patchJson("/api/v1/admin/tenancy/plans/{$plan['id']}", [
            'code' => 'full', 'name' => 'Full', 'price_minor' => 49900, 'currency' => 'PEN',
            'features' => ['site_templates'],
        ])->assertOk()->assertJsonPath('data.features', ['site_templates']);
    }

    public function test_unimplemented_features_cannot_be_sold_in_a_plan(): void
    {
        $this->actingAs($this->operatorSuperadmin);

        // Una función reservada pero sin implementar (vapor) no se puede asignar a un plan.
        $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'vapor', 'name' => 'Vapor', 'price_minor' => 100, 'currency' => 'PEN',
            'features' => ['site_templates', 'ai_assistant'],
        ])->assertStatus(422);

        // Pero un plan que YA la tuviera (legado) se sigue pudiendo editar sin perderla.
        $plan = \App\Modules\Tenancy\Models\SaasPlan::query()->create([
            'code' => 'legacy', 'name' => 'Legacy', 'price_minor' => 100, 'currency' => 'PEN',
            'features' => ['site_templates', 'ai_assistant'], 'status' => 'active',
        ]);
        $this->patchJson("/api/v1/admin/tenancy/plans/{$plan->id}", [
            'code' => 'legacy', 'name' => 'Legacy', 'price_minor' => 200, 'currency' => 'PEN',
            'features' => ['site_templates', 'ai_assistant'],
        ])->assertOk();
    }

    public function test_tenant_onboarding_creates_brand_and_installs_chosen_template(): void
    {
        $this->actingAs($this->operatorSuperadmin);
        $this->seed(\Database\Seeders\SiteTemplateSeeder::class);
        $template = DB::table('site_templates')->where('status', 'published')->first();

        $res = $this->postJson('/api/v1/admin/tenancy/tenants', [
            'name' => 'Hosting Juan', 'slug' => 'hosting-juan',
            'admin_name' => 'Juan', 'admin_email' => 'juan@hostingjuan.test',
            'has_commercial_site' => true, 'commercial_site_url' => 'https://hostingjuan.com',
            'site_template_id' => $template->id,
        ])->assertCreated();

        $tenantId = $res->json('data.id');
        $brandId = $res->json('meta.brand.id');

        $this->assertNotEmpty($brandId);
        $this->assertSame('queued', $res->json('meta.site_install.status'));
        $this->assertDatabaseHas('brands', ['id' => $brandId, 'organization_id' => $tenantId, 'domain' => 'https://hostingjuan.com', 'status' => 'active']);
        $this->assertDatabaseHas('legal_entities', ['organization_id' => $tenantId]);
        $this->assertDatabaseHas('site_template_installs', ['brand_id' => $brandId, 'status' => 'queued']);
    }

    public function test_tenant_without_template_gets_brand_but_no_install(): void
    {
        $this->actingAs($this->operatorSuperadmin);

        $res = $this->postJson('/api/v1/admin/tenancy/tenants', [
            'name' => 'Hosting Sin Sitio', 'slug' => 'hosting-sinsitio',
            'admin_name' => 'Ana', 'admin_email' => 'ana@sinsitio.test',
            'has_commercial_site' => false,
        ])->assertCreated();

        $brandId = $res->json('meta.brand.id');
        $this->assertNotEmpty($brandId);
        $this->assertNull($res->json('meta.site_install'));
        $this->assertDatabaseHas('brands', ['id' => $brandId, 'domain' => null]);
        $this->assertSame(0, DB::table('site_template_installs')->where('brand_id', $brandId)->count());
    }

    public function test_commercial_site_url_is_required_when_has_commercial_site_is_true(): void
    {
        $this->actingAs($this->operatorSuperadmin);

        $this->postJson('/api/v1/admin/tenancy/tenants', [
            'name' => 'Hosting X', 'slug' => 'hosting-x',
            'admin_name' => 'X', 'admin_email' => 'x@hx.test',
            'has_commercial_site' => true,
        ])->assertStatus(422)->assertJsonValidationErrors(['commercial_site_url']);
    }

    public function test_new_tenant_admin_can_log_in_with_the_temporary_password(): void
    {
        [$admin, $password] = $this->provisionTenant('hosting-c', 'adminc@hostingc.test');
        $loginUrl = $this->tenantLoginUrl($admin, 'hostingc');

        $this->postJson($loginUrl, ['email' => $admin->email, 'password' => $password])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', false)
            ->assertJsonPath('data.user.email', $admin->email);
    }

    public function test_suspended_tenant_user_can_log_in_read_only(): void
    {
        // RN-TEN-009 (W2): un inquilino suspendido SÍ entra, en solo lectura, para
        // pagar/exportar/ver/soporte y reactivarse. El 423 bloquea sus escrituras
        // (ver SubscriptionLifecycleTest); aquí solo se comprueba que el login ya no bloquea.
        [$admin, $password] = $this->provisionTenant('hosting-d', 'admind@hostingd.test');
        $loginUrl = $this->tenantLoginUrl($admin, 'hostingd');
        Organization::query()->whereKey($admin->organization_id)->update(['status' => 'suspended', 'saas_status' => 'suspended']);

        // RN-TEN-009: aunque esté suspendido, el host del inquilino resuelve su
        // organización y el login por organización (D-53) encuentra al admin.
        $this->postJson($loginUrl, ['email' => $admin->email, 'password' => $password])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', false)
            ->assertJsonPath('data.user.email', $admin->email);
    }

    public function test_operator_can_suspend_and_reactivate_a_tenant(): void
    {
        [$admin] = $this->provisionTenantWithPlan('hosting-e', 'admine@hostinge.test');
        $tenantId = $admin->organization_id;
        // El contrato solo permite suspender desde mora (docs/03 §32).
        DB::table('tenant_accounts')->where('tenant_organization_id', $tenantId)
            ->update(['status' => 'past_due', 'activated_at' => now(), 'past_due_since' => now()]);

        $this->loginWithMfa($this->operatorSuperadmin);
        $this->postJson("/api/v1/admin/tenancy/tenants/{$tenantId}/suspend")->assertOk();
        $this->assertDatabaseHas('organizations', ['id' => $tenantId, 'status' => 'suspended', 'saas_status' => 'suspended']);

        $this->postJson("/api/v1/admin/tenancy/tenants/{$tenantId}/reactivate")->assertOk();
        $this->assertDatabaseHas('organizations', ['id' => $tenantId, 'status' => 'active', 'saas_status' => 'active']);
    }

    public function test_superadmin_of_a_tenant_cannot_manage_the_platform(): void
    {
        [$admin] = $this->provisionTenant('hosting-f', 'adminf@hostingf.test');
        $tenantId = $admin->organization_id;

        $tenantSuper = User::factory()
            ->state(['organization_id' => $tenantId, 'type' => 'staff'])
            ->withPassword(self::PASSWORD)
            ->state(['mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])
            ->create();
        $role = Role::query()->withoutGlobalScope('organization')
            ->where('organization_id', $tenantId)->where('code', 'superadmin')->firstOrFail();
        $tenantSuper->roles()->attach($role->id, ['organization_id' => $tenantId]);

        $this->actingAs($tenantSuper);
        // La frontera del operador lo corta aunque tenga el permiso tenancy.*.
        $this->assertProblem($this->getJson('/api/v1/admin/tenancy/tenants'), 403, 'forbidden');
    }

    public function test_operator_admin_without_superadmin_is_denied_tenancy(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->actingAs($admin);
        // admin tiene tenancy.* denegado por el seeder.
        $this->assertProblem($this->getJson('/api/v1/admin/tenancy/tenants'), 403, 'forbidden');
    }

    public function test_plan_limits_are_enforced_from_real_usage(): void
    {
        $this->actingAs($this->operatorSuperadmin);
        $plan = $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'solo', 'name' => 'Solo', 'price_minor' => 1000, 'currency' => 'PEN',
            'max_staff_users' => 1, 'max_customers' => 5, 'max_services' => 10,
        ])->assertCreated()->json('data');

        [$admin] = $this->provisionTenant('hosting-lim', 'adminlim@hostinglim.test');
        $tid = $admin->organization_id;
        DB::table('organizations')->where('id', $tid)->update(['saas_plan_id' => $plan['id']]);

        $limits = app(PlanLimits::class);
        // El admin provisionado ya ocupa el único cupo de staff del plan.
        $this->assertSame(1, $limits->usage($tid)['staff_users']);
        try {
            $limits->assertCanAdd('staff_users', 1, $tid);
            $this->fail('Se esperaba plan_limit_reached al exceder el tope de staff.');
        } catch (ProblemException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('plan_limit_reached', $e->problemCode);
        }
        // Clientes: 0 de 5 → permitido.
        $limits->assertCanAdd('customers', 1, $tid);
        // La organización operadora no tiene plan → ilimitada.
        $opId = (string) Organization::query()->where('is_operator', true)->value('id');
        $limits->assertCanAdd('staff_users', 999, $opId);
        $this->addToAssertionCount(1);
    }

    public function test_expired_subscription_goes_past_due_then_suspends_after_grace_and_can_be_renewed(): void
    {
        // Un plan activo de la operadora para que el alta cree la cuenta canónica
        // (tenant_accounts), de la que depende el ciclo de vida de la suscripción.
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        SaasPlan::query()->create(['code' => 'exp', 'name' => 'Exp', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        [$admin] = $this->provisionTenant('hosting-exp', 'adminexp@hostingexp.test');
        $tid = $admin->organization_id;
        // Cuenta ya activa (pagó): el vencimiento de una PRUEBA va por trial_ends_at (RN-TEN-008).
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->update(['status' => 'active', 'activated_at' => now()->subMonth()]);
        // Venció ayer.
        DB::table('organizations')->where('id', $tid)->update([
            'saas_renewal_date' => now()->subDay()->toDateString(), 'saas_status' => 'active', 'status' => 'active',
        ]);

        // Fase 1: la primera ejecución marca MORA, no suspende (RN-TEN-008). El espejo
        // sigue activo (saas_status no tiene past_due); la cuenta canónica pasa a past_due.
        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'past_due']);
        $this->assertDatabaseHas('organizations', ['id' => $tid, 'status' => 'active']);

        // Fase 2: con la gracia cumplida (mora anterior al corte) → suspended (RN-TEN-009).
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)
            ->update(['past_due_since' => now()->subDays(60)]);
        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();
        $this->assertDatabaseHas('organizations', ['id' => $tid, 'status' => 'suspended', 'saas_status' => 'suspended']);
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'suspended']);

        // El operador renueva → vuelve a activo con la nueva fecha.
        $this->actingAs($this->operatorSuperadmin);
        $future = now()->addMonth()->toDateString();
        $this->postJson("/api/v1/admin/tenancy/tenants/{$tid}/renew", ['saas_renewal_date' => $future])
            ->assertOk()
            ->assertJsonPath('data.saas_status', 'active')
            ->assertJsonPath('data.saas_renewal_date', $future);
        $this->assertDatabaseHas('organizations', ['id' => $tid, 'status' => 'active', 'saas_status' => 'active']);
    }

    public function test_operator_mutations_keep_the_canonical_tenant_account_in_sync(): void
    {
        $this->actingAs($this->operatorSuperadmin);
        $planA = $this->postJson('/api/v1/admin/tenancy/plans', ['code' => 'a', 'name' => 'A', 'price_minor' => 1000, 'currency' => 'PEN', 'max_staff_users' => 5, 'max_customers' => 10, 'max_services' => 20])->assertCreated()->json('data');
        $planB = $this->postJson('/api/v1/admin/tenancy/plans', ['code' => 'b', 'name' => 'B', 'price_minor' => 2000, 'currency' => 'PEN', 'max_staff_users' => 50, 'max_customers' => 100, 'max_services' => 200])->assertCreated()->json('data');

        $tid = $this->postJson('/api/v1/admin/tenancy/tenants', [
            'name' => 'Sync', 'slug' => 'sync-co', 'saas_plan_id' => $planA['id'],
            'admin_name' => 'Admin', 'admin_email' => 'admin@sync.test',
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'saas_plan_id' => $planA['id'], 'status' => 'trial']);
        $this->assertDatabaseHas('tenant_lifecycle_events', ['to_status' => 'trial', 'from_status' => null]);

        // Cambiar plan → se refleja en la cuenta canónica (no solo en el espejo).
        $this->patchJson("/api/v1/admin/tenancy/tenants/{$tid}/plan", ['saas_plan_id' => $planB['id']])->assertOk();
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'saas_plan_id' => $planB['id']]);
        $this->assertDatabaseHas('organizations', ['id' => $tid, 'saas_plan_id' => $planB['id']]);

        // Activar (trial → active) y, tras caer en mora, suspender → 'suspended' con timestamp y evento.
        $this->postJson("/api/v1/admin/tenancy/tenants/{$tid}/activate")->assertOk()->assertJsonPath('data.saas_status', 'active');
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->update(['status' => 'past_due', 'past_due_since' => now()]);
        $this->loginWithMfa($this->operatorSuperadmin);
        $this->postJson("/api/v1/admin/tenancy/tenants/{$tid}/suspend")->assertOk();
        $account = DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->first();
        $this->assertSame('suspended', $account->status);
        $this->assertNotNull($account->suspended_at);
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $account->id, 'from_status' => 'past_due', 'to_status' => 'suspended']);

        // Reactivar → vuelve a 'active'.
        $this->postJson("/api/v1/admin/tenancy/tenants/{$tid}/reactivate")->assertOk()->assertJsonPath('data.saas_status', 'active');
        $this->assertDatabaseHas('tenant_accounts', ['tenant_organization_id' => $tid, 'status' => 'active']);
    }

    public function test_operator_grants_and_revokes_a_feature_outside_the_plan(): void
    {
        $this->actingAs($this->operatorSuperadmin);
        $plan = $this->postJson('/api/v1/admin/tenancy/plans', [
            'code' => 'sinvault', 'name' => 'Sin Vault', 'price_minor' => 1000, 'currency' => 'PEN',
        ])->assertCreated()->json('data');
        // El plan no incluye 'vault'.
        DB::table('saas_plans')->where('id', $plan['id'])->update(['features' => json_encode(['kpi_dashboard'])]);

        [$admin] = $this->provisionTenant('hosting-feat', 'adminfeat@hostingfeat.test');
        $tid = $admin->organization_id;
        DB::table('organizations')->where('id', $tid)->update(['saas_plan_id' => $plan['id']]);
        DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->update(['saas_plan_id' => $plan['id']]);

        $this->actingAs($this->operatorSuperadmin);
        $show = $this->getJson("/api/v1/admin/tenancy/tenants/{$tid}")->assertOk()->json('data');
        $this->assertNotContains('vault', $show['features']);

        // Conceder la función 'vault' (fuera del plan).
        $granted = $this->postJson("/api/v1/admin/tenancy/tenants/{$tid}/features", ['feature_code' => 'vault'])
            ->assertOk()->json('data');
        $this->assertContains('vault', $granted['features']);
        $this->assertDatabaseHas('saas_addons', ['kind' => 'feature', 'feature_code' => 'vault']);

        // Idempotente: concederla otra vez no crea una segunda concesión activa.
        $this->postJson("/api/v1/admin/tenancy/tenants/{$tid}/features", ['feature_code' => 'vault'])->assertOk();
        $accountId = (string) DB::table('tenant_accounts')->where('tenant_organization_id', $tid)->value('id');
        $this->assertSame(1, (int) DB::table('tenant_addons')->where('tenant_account_id', $accountId)->where('status', 'active')->count());

        // Retirar la función.
        $revoked = $this->deleteJson("/api/v1/admin/tenancy/tenants/{$tid}/features/vault")
            ->assertOk()->json('data');
        $this->assertNotContains('vault', $revoked['features']);
    }

    /**
     * @return array{0: User, 1: string}
     */
    private function provisionTenant(string $slug, string $email): array
    {
        app(CurrentOrganization::class)->set(
            Organization::query()->where('is_operator', true)->value('id')
        );
        $result = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug,
            'admin_name' => 'Admin', 'admin_email' => $email,
        ]);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        return [$result['admin'], $result['temporary_password']];
    }

    /**
     * D-53: el admin de un inquilino entra por el host de SU organización
     * (`<subdominio>.<base>`), no por el del operador. Fija el dominio base,
     * asigna el subdominio a la organización y devuelve la URL absoluta de login,
     * de modo que ResolveTenantFromHost resuelva el inquilino antes de autenticar.
     */
    private function tenantLoginUrl(User $admin, string $subdomain): string
    {
        config(['hub.tenancy.base_domain' => 'hub.test']);
        Organization::query()->whereKey($admin->organization_id)->update(['subdomain' => $subdomain]);

        return 'http://'.$subdomain.'.hub.test/api/v1/auth/login';
    }

    private function loginWithMfa(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => Totp::code($user->mfa_secret)])->assertOk();
    }

    /** Como provisionTenant, pero con un plan activo para que exista la cuenta canónica. */
    private function provisionTenantWithPlan(string $slug, string $email): array
    {
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        SaasPlan::query()->create(['code' => 'p-'.$slug, 'name' => 'P', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        return $this->provisionTenant($slug, $email);
    }
}
