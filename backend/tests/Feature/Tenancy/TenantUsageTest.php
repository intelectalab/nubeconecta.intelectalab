<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Modules\Identity\Models\Organization;
use App\Models\User;
use App\Modules\Notifications\Models\UserNotification;
use App\Modules\Tenancy\Events\TenantUsageWarning;
use App\Modules\Tenancy\Jobs\ComputeTenantUsage;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\PlanLimits;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** RN-TEN-011: consumo diario, aviso al umbral, gracia, bloqueo de altas y guard de cambio de plan. */
final class TenantUsageTest extends IdentityTestCase
{
    private const NOW = '2026-12-19 10:00:00';

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
        $this->super = $this->makeUser(['superadmin'], 'Passw0rd!x-long-1', mfa: true);
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        SaasPlan::query()->create(['code' => 'usage', 'name' => 'Usage', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0:User,1:string,2:string,3:string} admin, org del inquilino, cuenta, marca */
    private function tenant(string $slug, array $planLimits = ['max_customers' => 100, 'max_brands' => 10, 'max_staff_users' => 10]): array
    {
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        $r = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug, 'admin_name' => 'Admin', 'admin_email' => "a@{$slug}.test",
        ]);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        $admin = $r['admin'];
        DB::table('users')->where('id', $admin->id)->update(['must_change_password' => false, 'mfa_secret' => \App\Modules\Identity\Services\Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()]);
        $admin->refresh();
        $orgId = (string) $admin->organization_id;
        $acc = DB::table('tenant_accounts')->where('tenant_organization_id', $orgId)->first();
        DB::table('tenant_accounts')->where('id', $acc->id)->update(['status' => 'active', 'activated_at' => now()->subMonth()]);
        DB::table('saas_plans')->where('id', $acc->saas_plan_id)->update($planLimits);

        $legal = (string) Str::uuid();
        DB::table('legal_entities')->insert(['id' => $legal, 'organization_id' => $orgId, 'legal_name' => 'Inq SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20000000001', 'country' => 'PE', 'currency' => 'PEN']);
        $brand = (string) Str::uuid();
        DB::table('brands')->insert(['id' => $brand, 'organization_id' => $orgId, 'code' => 'b-'.$slug, 'name' => 'Marca', 'default_legal_entity_id' => $legal, 'status' => 'active', 'locale' => 'es']);

        return [$admin, $orgId, (string) $acc->id, $brand];
    }

    private function seedCustomers(string $orgId, string $brand, int $n, string $status = 'active'): void
    {
        for ($i = 0; $i < $n; $i++) {
            $name = 'Cli '.Str::random(8);
            DB::table('customers')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $orgId, 'code' => 'CLI'.Str::upper(Str::random(6)), 'type' => 'company',
                'legal_name' => $name, 'normalized_name' => Str::lower($name), 'country' => 'PE', 'currency' => 'PEN',
                'origin_brand_id' => $brand, 'status' => $status,
            ]);
        }
    }

    private function run_(): int
    {
        $this->app->forgetScopedInstances();

        return app()->call([new ComputeTenantUsage, 'handle']);
    }

    private function snap(string $acc, ?string $date = null): ?object
    {
        return DB::table('tenant_usage_snapshots')->where('tenant_account_id', $acc)->where('snapshot_date', $date ?? now()->toDateString())->first();
    }

    private function seedSnapshot(string $acc, string $date, bool $over): void
    {
        DB::table('tenant_usage_snapshots')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => DB::table('tenant_accounts')->where('id', $acc)->value('organization_id'),
            'tenant_account_id' => $acc, 'snapshot_date' => $date,
            'active_customers' => 0, 'brands' => 0, 'staff_users' => 0, 'storage_mb' => 0, 'over_limit' => $over,
        ]);
    }

    private function newCustomer(string $brand): array
    {
        return ['type' => 'company', 'legal_name' => 'Cliente Nuevo SAC', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand];
    }

    public function test_job_counts_usage_and_writes_an_idempotent_snapshot(): void
    {
        Event::fake([TenantUsageWarning::class]);
        [, $org, $acc, $brand] = $this->tenant('u-count');
        $this->seedCustomers($org, $brand, 3);
        $this->seedCustomers($org, $brand, 2, 'inactive');   // no cuentan: solo clientes activos

        $this->run_();
        $s = $this->snap($acc);
        $this->assertSame(3, (int) $s->active_customers);
        $this->assertSame(app(PlanLimits::class)->usage($org)['brands'], (int) $s->brands);
        $this->assertGreaterThanOrEqual(2, (int) $s->brands);   // la marca del alta + la de la prueba
        $this->assertGreaterThanOrEqual(1, (int) $s->staff_users);
        $this->assertSame(app(PlanLimits::class)->usage($org)['staff_users'], (int) $s->staff_users);
        $this->assertFalse((bool) $s->over_limit);

        $this->seedCustomers($org, $brand, 1);
        $this->run_();   // mismo día: actualiza la misma fila
        $this->assertSame(1, DB::table('tenant_usage_snapshots')->where('tenant_account_id', $acc)->count());
        $this->assertSame(4, (int) $this->snap($acc)->active_customers);
    }

    public function test_over_limit_is_flagged_and_null_limits_never_exceed(): void
    {
        Event::fake([TenantUsageWarning::class]);
        [, $org, $acc, $brand] = $this->tenant('u-over', ['max_customers' => 2, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 3);
        $this->run_();
        $this->assertTrue((bool) $this->snap($acc)->over_limit);

        [, $org2, $acc2, $brand2] = $this->tenant('u-free', ['max_customers' => null, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org2, $brand2, 5);
        $this->run_();
        $this->assertFalse((bool) $this->snap($acc2)->over_limit);
        Event::assertNotDispatched(TenantUsageWarning::class, fn ($e) => $e->tenantAccountId === $acc2);
    }

    public function test_91_percent_triggers_one_warning_and_a_notification_not_daily_spam(): void
    {
        [$admin, $org, $acc, $brand] = $this->tenant('u-warn', ['max_customers' => 100, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 91);

        Event::fake([TenantUsageWarning::class]);
        $this->run_();
        $this->run_();   // misma corrida del día: no repite
        Event::assertDispatchedTimes(TenantUsageWarning::class, 1);
        Event::assertDispatched(TenantUsageWarning::class, fn ($e) => $e->metric === 'customers' && $e->percent === 91 && ! $e->overLimit);

        // Al día siguiente, sin haber cruzado nada nuevo, no se vuelve a avisar.
        Carbon::setTestNow(now()->addDay());
        $this->run_();
        Event::assertDispatchedTimes(TenantUsageWarning::class, 1);
    }

    public function test_warning_listener_notifies_tenant_staff(): void
    {
        [$admin, $org, , $brand] = $this->tenant('u-notify', ['max_customers' => 10, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 10);
        $this->run_();

        $this->assertTrue(
            DB::table('user_notifications')->where('organization_id', $org)->where('type', 'tenancy.usage_warning')->exists(),
            'El personal del inquilino recibe el aviso en la campana.',
        );
        $this->assertNotNull(UserNotification::query()->withoutGlobalScopes()->where('user_id', $admin->id)->first());
    }

    public function test_expired_grace_blocks_new_customer_but_view_and_edit_still_work(): void
    {
        [$admin, $org, $acc, $brand] = $this->tenant('u-block', ['max_customers' => 3, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 3);
        $existing = (string) DB::table('customers')->where('organization_id', $org)->value('id');
        $this->setSetting('tenancy.usage.over_limit_grace_days', 7);
        // Racha de exceso iniciada hace 10 días → plazo vencido.
        for ($d = 10; $d >= 0; $d--) {
            $this->seedSnapshot($acc, now()->subDays($d)->toDateString(), true);
        }

        $this->actingAs($admin);
        $r = $this->postJson('/api/v1/admin/customers', $this->newCustomer($brand));
        $this->assertProblem($r, 422, 'plan_limit_reached');

        $this->getJson("/api/v1/admin/customers/{$existing}")->assertOk();
        $version = (int) DB::table('customers')->where('id', $existing)->value('version');
        $this->patchJson("/api/v1/admin/customers/{$existing}", ['version' => $version, 'trade_name' => 'Editado'])->assertOk();
        $this->assertSame(3, DB::table('customers')->where('organization_id', $org)->count(), 'Nada se borra.');
    }

    public function test_within_grace_over_limit_creation_is_not_blocked(): void
    {
        [$admin, $org, $acc, $brand] = $this->tenant('u-grace', ['max_customers' => 3, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 3);
        $this->setSetting('tenancy.usage.over_limit_grace_days', 7);
        $this->seedSnapshot($acc, now()->subDays(2)->toDateString(), true);
        $this->seedSnapshot($acc, now()->subDay()->toDateString(), true);

        $this->actingAs($admin);
        $this->postJson('/api/v1/admin/customers', $this->newCustomer($brand))->assertCreated();
    }

    public function test_a_clean_snapshot_resets_the_streak(): void
    {
        [, $org, $acc] = $this->tenant('u-reset', ['max_customers' => 3, 'max_brands' => null, 'max_staff_users' => null]);
        $this->setSetting('tenancy.usage.over_limit_grace_days', 7);
        $this->seedSnapshot($acc, now()->subDays(12)->toDateString(), true);
        $this->seedSnapshot($acc, now()->subDays(5)->toDateString(), false);
        $this->seedSnapshot($acc, now()->subDay()->toDateString(), true);

        $state = app(PlanLimits::class)->overLimitState($org);
        $this->assertTrue($state['over']);
        $this->assertSame(now()->subDay()->toDateString(), $state['since']->toDateString());
        $this->assertTrue($state['in_grace']);
    }

    public function test_unlimited_plan_never_blocks(): void
    {
        [$admin, $org, $acc, $brand] = $this->tenant('u-unl', ['max_customers' => null, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 5);
        for ($d = 20; $d >= 0; $d--) {
            $this->seedSnapshot($acc, now()->subDays($d)->toDateString(), true);
        }
        $this->actingAs($admin);
        $this->postJson('/api/v1/admin/customers', $this->newCustomer($brand))->assertCreated();
    }

    public function test_addon_blocks_extend_the_effective_limit(): void
    {
        [, $org, $acc, $brand] = $this->tenant('u-addon', ['max_customers' => 3, 'max_brands' => null, 'max_staff_users' => null]);
        $operator = (string) DB::table('organizations')->where('is_operator', true)->value('id');
        $addon = (string) Str::uuid();
        DB::table('saas_addons')->insert(['id' => $addon, 'organization_id' => $operator, 'code' => 'blk', 'name' => 'Bloque', 'kind' => 'extra_customers_block', 'unit_size' => 50, 'price_minor' => 0, 'currency' => 'USD', 'billing_period' => 'monthly', 'status' => 'active']);
        DB::table('tenant_addons')->insert(['id' => (string) Str::uuid(), 'organization_id' => $operator, 'tenant_account_id' => $acc, 'saas_addon_id' => $addon, 'quantity' => 2, 'status' => 'active', 'starts_at' => now()]);

        $this->assertSame(103, app(PlanLimits::class)->limits($org)['customers']);
        $this->seedCustomers($org, $brand, 50);
        $this->run_();
        $this->assertFalse((bool) $this->snap($acc)->over_limit);
    }

    public function test_downgrade_below_current_usage_is_rejected(): void
    {
        [, $org, , $brand] = $this->tenant('u-down');
        $this->seedCustomers($org, $brand, 5);

        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        $small = SaasPlan::query()->create(['code' => 'tiny', 'name' => 'Tiny', 'price_minor' => 100, 'currency' => 'PEN', 'status' => 'active', 'max_customers' => 3]);
        $ok = SaasPlan::query()->create(['code' => 'roomy', 'name' => 'Roomy', 'price_minor' => 100, 'currency' => 'PEN', 'status' => 'active', 'max_customers' => 50]);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        $this->actingAs($this->super);
        $this->assertProblem($this->patchJson("/api/v1/admin/tenancy/tenants/{$org}/plan", ['saas_plan_id' => $small->id]), 422, 'plan_limit_reached');
        $this->patchJson("/api/v1/admin/tenancy/tenants/{$org}/plan", ['saas_plan_id' => $ok->id])->assertOk();
    }

    public function test_usage_never_counts_other_organizations(): void
    {
        [, $orgA, $accA, $brandA] = $this->tenant('u-iso-a');
        [, $orgB, $accB, $brandB] = $this->tenant('u-iso-b');
        $this->seedCustomers($orgA, $brandA, 4);
        $this->seedCustomers($orgB, $brandB, 1);
        $this->run_();
        $this->assertSame(4, (int) $this->snap($accA)->active_customers);
        $this->assertSame(1, (int) $this->snap($accB)->active_customers);
        $this->assertSame(1, app(PlanLimits::class)->usage($orgB)['customers']);
    }

    public function test_non_operational_accounts_are_not_measured(): void
    {
        [, , $acc] = $this->tenant('u-susp');
        DB::table('tenant_accounts')->where('id', $acc)->update(['status' => 'suspended', 'suspended_at' => now()]);
        $this->run_();
        $this->assertNull($this->snap($acc));
    }

    public function test_hard_cap_without_a_measured_excess_still_rejects(): void
    {
        [, $org, , $brand] = $this->tenant('u-hard', ['max_customers' => 2, 'max_brands' => null, 'max_staff_users' => null]);
        $this->seedCustomers($org, $brand, 2);
        try {
            app(PlanLimits::class)->assertCanAdd('customers', 1, $org);
            $this->fail('Se esperaba plan_limit_reached');
        } catch (ProblemException $e) {
            $this->assertSame('plan_limit_reached', $e->problemCode);
        }
    }
}
