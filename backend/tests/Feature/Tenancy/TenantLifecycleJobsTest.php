<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Jobs\Lifecycle\CancelSuspendedTenants;
use App\Modules\Tenancy\Jobs\Lifecycle\CloseCancelledTenants;
use App\Modules\Tenancy\Jobs\Lifecycle\ExpireTenantTrials;
use App\Modules\Tenancy\Jobs\Lifecycle\MarkPastDueTenants;
use App\Modules\Tenancy\Jobs\Lifecycle\SuspendPastDueTenants;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Jobs del ciclo de vida del inquilino (docs/03 §32, RN-TEN-008/009/010). */
final class TenantLifecycleJobsTest extends IdentityTestCase
{
    private const NOW = '2026-12-19 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::NOW);
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        SaasPlan::query()->create(['code' => 'lc', 'name' => 'LC', 'price_minor' => 1000, 'currency' => 'PEN', 'status' => 'active']);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return string id de la cuenta canónica (tenant_accounts) */
    private function account(string $slug, array $set = []): string
    {
        app(CurrentOrganization::class)->set(Organization::query()->where('is_operator', true)->value('id'));
        $r = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug, 'admin_name' => 'Admin', 'admin_email' => "a@{$slug}.test",
        ]);
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();

        $id = (string) DB::table('tenant_accounts')->where('tenant_organization_id', $r['admin']->organization_id)->value('id');
        if ($set !== []) {
            DB::table('tenant_accounts')->where('id', $id)->update($set);
        }

        return $id;
    }

    private function statusOf(string $id): string
    {
        return (string) DB::table('tenant_accounts')->where('id', $id)->value('status');
    }

    private function events(string $id): int
    {
        return DB::table('tenant_lifecycle_events')->where('tenant_account_id', $id)->count();
    }

    private function runJob(string $job): int
    {
        return app()->call([new $job, 'handle']);
    }

    /** Simula la exportación generada al cancelar (docs/03 §32 exige su presencia para cerrar). */
    private function giveExport(string $accountId): void
    {
        $orgId = (string) DB::table('tenant_accounts')->where('id', $accountId)->value('organization_id');
        $fileId = (string) Str::uuid();
        DB::table('files')->insert([
            'id' => $fileId, 'organization_id' => $orgId, 'disk' => 'local', 'path' => "exports/{$fileId}.zip",
            'original_name' => 'export.zip', 'mime_type' => 'application/zip', 'size_bytes' => 10,
            'visibility' => 'internal', 'scan_status' => 'clean', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tenant_accounts')->where('id', $accountId)->update(['data_export_file_id' => $fileId]);
    }

    public function test_expired_trial_without_payment_goes_past_due_and_future_trial_is_untouched(): void
    {
        $due = $this->account('t-due', ['trial_ends_at' => now()->subHour()]);
        $future = $this->account('t-future', ['trial_ends_at' => now()->addDays(3)]);
        $before = $this->events($due);

        $this->assertSame(1, $this->runJob(ExpireTenantTrials::class));
        $this->assertSame('past_due', $this->statusOf($due));
        $this->assertSame('trial', $this->statusOf($future));
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $due, 'from_status' => 'trial', 'to_status' => 'past_due', 'actor_type' => 'system']);

        $this->assertSame(0, $this->runJob(ExpireTenantTrials::class));   // idempotente
        $this->assertSame($before + 1, $this->events($due));
    }

    public function test_expired_trial_with_paid_invoice_or_free_plan_goes_active(): void
    {
        $free = $this->account('t-free', ['trial_ends_at' => now()->subMinute()]);
        $freePlan = (string) Str::uuid();
        $opId = (string) DB::table('organizations')->where('is_operator', true)->value('id');
        DB::table('saas_plans')->insert(['id' => $freePlan, 'organization_id' => $opId, 'code' => 'free', 'name' => 'Free', 'price_minor' => 0, 'currency' => 'PEN', 'status' => 'active']);
        DB::table('tenant_accounts')->where('id', $free)->update(['saas_plan_id' => $freePlan]);

        // Prueba vencida pero con la factura del plan pagada → activa (no solo el plan gratuito).
        $paid = $this->account('t-paid', ['trial_ends_at' => now()->subMinute()]);
        $this->seedInvoice($paid, 'paid', now()->subDays(1)->toDateString());

        $this->runJob(ExpireTenantTrials::class);
        $this->assertSame('active', $this->statusOf($free));
        $this->assertSame('active', $this->statusOf($paid));
        $this->assertNotNull(DB::table('tenant_accounts')->where('id', $free)->value('activated_at'));
        $this->assertNotNull(DB::table('tenant_accounts')->where('id', $paid)->value('activated_at'));
    }

    public function test_active_with_overdue_invoice_goes_past_due_others_stay(): void
    {
        $overdue = $this->account('a-overdue', ['status' => 'active', 'activated_at' => now()->subMonth()]);
        $ok = $this->account('a-ok', ['status' => 'active', 'activated_at' => now()->subMonth()]);
        $this->seedInvoice($overdue, 'issued', now()->subDays(3)->toDateString());
        $this->seedInvoice($ok, 'issued', now()->addDays(3)->toDateString());

        $this->assertSame(1, $this->runJob(MarkPastDueTenants::class));
        $this->assertSame('past_due', $this->statusOf($overdue));
        $this->assertSame('active', $this->statusOf($ok));
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $overdue, 'to_status' => 'past_due']);

        $this->assertSame(0, $this->runJob(MarkPastDueTenants::class));
    }

    public function test_past_due_is_suspended_only_after_grace(): void
    {
        $old = $this->account('p-old', ['status' => 'past_due', 'activated_at' => now()->subMonth(), 'past_due_since' => now()->subDays(8)]);
        $recent = $this->account('p-recent', ['status' => 'past_due', 'activated_at' => now()->subMonth(), 'past_due_since' => now()->subDays(2)]);
        $this->setSetting('tenancy.past_due_grace_days', 7);

        $this->assertSame(1, $this->runJob(SuspendPastDueTenants::class));
        $this->assertSame('suspended', $this->statusOf($old));
        $this->assertSame('past_due', $this->statusOf($recent));
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $old, 'from_status' => 'past_due', 'to_status' => 'suspended']);
        $this->assertSame(0, $this->runJob(SuspendPastDueTenants::class));
    }

    public function test_suspended_is_cancelled_only_after_configured_days(): void
    {
        $old = $this->account('s-old', ['status' => 'suspended', 'activated_at' => now()->subMonths(3), 'suspended_at' => now()->subDays(31)]);
        $recent = $this->account('s-recent', ['status' => 'suspended', 'activated_at' => now()->subMonths(3), 'suspended_at' => now()->subDays(10)]);
        $this->setSetting('tenancy.suspended_to_cancel_days', 30);

        $this->assertSame(1, $this->runJob(CancelSuspendedTenants::class));
        $this->assertSame('cancelled', $this->statusOf($old));
        $this->assertSame('suspended', $this->statusOf($recent));
        $this->assertSame('Suspensión vencida', DB::table('tenant_accounts')->where('id', $old)->value('cancellation_reason'));
        $this->assertSame(0, $this->runJob(CancelSuspendedTenants::class));
    }

    public function test_cancelled_is_closed_after_export_retention(): void
    {
        $old = $this->account('c-old', ['status' => 'cancelled', 'cancelled_at' => now()->subDays(31)]);
        $recent = $this->account('c-recent', ['status' => 'cancelled', 'cancelled_at' => now()->subDays(5)]);
        $this->giveExport($old);   // docs/03 §32: sin exportación no se cierra
        $this->setSetting('tenancy.offboarding.export_retention_days', 30);

        $this->assertSame(1, $this->runJob(CloseCancelledTenants::class));
        $this->assertSame('closed', $this->statusOf($old));
        $this->assertSame('cancelled', $this->statusOf($recent));
        $this->assertNotNull(DB::table('tenant_accounts')->where('id', $old)->value('data_purge_after'));
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $old, 'from_status' => 'cancelled', 'to_status' => 'closed']);
        $this->assertSame(0, $this->runJob(CloseCancelledTenants::class));
    }

    public function test_cancelled_without_export_is_not_closed(): void
    {
        // docs/03 §32 / RN-TEN-010: el cierre exige la exportación generada; sin ella no se purga.
        $noExport = $this->account('c-noexp', ['status' => 'cancelled', 'cancelled_at' => now()->subDays(31)]);
        $this->setSetting('tenancy.offboarding.export_retention_days', 30);

        $this->assertSame(0, $this->runJob(CloseCancelledTenants::class));
        $this->assertSame('cancelled', $this->statusOf($noExport));

        $this->giveExport($noExport);   // en cuanto existe la exportación, cierra
        $this->assertSame(1, $this->runJob(CloseCancelledTenants::class));
        $this->assertSame('closed', $this->statusOf($noExport));
    }

    public function test_orchestrator_command_runs_the_chain_without_double_stepping(): void
    {
        $id = $this->account('o-chain', ['trial_ends_at' => now()->subDay()]);

        $this->artisan('tenancy:run-lifecycle')->assertSuccessful();
        $this->assertSame('past_due', $this->statusOf($id));   // no se suspende el mismo día
        $this->artisan('tenancy:expire-subscriptions')->assertSuccessful();   // alias
        $this->assertSame('past_due', $this->statusOf($id));
    }

    private function seedInvoice(string $accountId, string $status, string $due): void
    {
        $org = (string) DB::table('organizations')->where('is_operator', true)->value('id');
        $entity = DB::table('legal_entities')->where('organization_id', $org)->value('id')
            ?? tap((string) Str::uuid(), fn ($id) => DB::table('legal_entities')->insert(['id' => $id, 'organization_id' => $org, 'legal_name' => 'Emisora SAC', 'tax_id' => '20000000001']));
        $brand = DB::table('brands')->where('organization_id', $org)->value('id')
            ?? tap((string) Str::uuid(), fn ($id) => DB::table('brands')->insert(['id' => $id, 'organization_id' => $org, 'code' => 'lc', 'name' => 'LC', 'default_legal_entity_id' => $entity]));
        $customer = (string) Str::uuid();
        DB::table('customers')->insert([
            'id' => $customer, 'organization_id' => $org, 'code' => 'CLI-'.substr($customer, 0, 6), 'type' => 'company',
            'legal_name' => 'Inquilino '.$customer, 'normalized_name' => $customer, 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand,
        ]);
        DB::table('invoices')->insert([
            'organization_id' => $org, 'legal_entity_id' => $entity, 'brand_id' => $brand, 'customer_id' => $customer,
            'type' => 'invoice', 'status' => $status, 'series' => 'F001', 'number' => random_int(1, 99999), 'currency' => 'PEN',
            'issue_date' => now()->subDays(10)->toDateString(), 'due_date' => $due, 'issued_at' => now()->subDays(10),
            'subtotal_minor' => 1000, 'total_minor' => 1000, 'balance_minor' => $status === 'paid' ? 0 : 1000,
        ]);
        DB::table('tenant_accounts')->where('id', $accountId)->update(['operator_customer_id' => $customer]);
    }
}
