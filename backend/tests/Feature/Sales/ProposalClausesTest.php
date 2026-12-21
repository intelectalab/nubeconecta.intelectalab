<?php

declare(strict_types=1);

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Identity\Services\Totp;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Biblioteca de condiciones de propuestas, Tramo 2 de §30 (RN-SAL-015).
 */
final class ProposalClausesTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private string $operatorOrg;
    private int $key = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $operator = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        $this->operatorOrg = (string) $operator->organization_id;
    }

    private function key(): array { return ['Idempotency-Key' => 'project-quote-'.(++$this->key).'-'.Str::random(8)]; }

    /** @param list<string> $features @return array{0:User,1:TenantAccount} */
    private function makeTenant(array $features = ['custom_projects']): array
    {
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $suffix = strtolower(Str::random(6));
        $plan = SaasPlan::query()->create([
            'code' => 'plan-'.$suffix, 'name' => 'Plan '.$suffix, 'price_minor' => 9900, 'currency' => 'PEN', 'features' => $features,
        ]);
        $result = app(TenantProvisioner::class)->create([
            'name' => 'Agencia '.$suffix, 'slug' => 'agencia-'.$suffix, 'admin_name' => 'Admin '.$suffix,
            'admin_email' => 'admin-'.$suffix.'@agencia.test', 'saas_plan_id' => $plan->id, 'skip_account' => true,
        ]);
        $admin = $result['admin'];
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])->save();

        app(CurrentOrganization::class)->set($this->operatorOrg);
        $account = TenantAccount::query()->create([
            'tenant_organization_id' => $result['organization']->id, 'legal_name' => 'Agencia '.$suffix.' SAC',
            'country' => 'PE', 'contact_name' => 'Admin '.$suffix, 'contact_email' => 'admin-'.$suffix.'@agencia.test',
            'subdomain' => 'agencia'.$suffix, 'saas_plan_id' => $plan->id, 'billing_cycle' => 'monthly',
            'status' => 'active', 'activated_at' => now(),
        ]);

        return [$admin->refresh(), $account->refresh()];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    private function grantAddon(string $accountId, string $featureCode): void
    {
        $addonId = (string) Str::uuid();
        DB::table('saas_addons')->insert([
            'id' => $addonId, 'organization_id' => $this->operatorOrg, 'code' => 'feat-'.substr($addonId, 0, 8),
            'name' => 'Función', 'kind' => 'feature', 'feature_code' => $featureCode,
            'price_minor' => 0, 'currency' => 'USD', 'billing_period' => 'one_time', 'status' => 'active',
        ]);
        DB::table('tenant_addons')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->operatorOrg, 'tenant_account_id' => $accountId,
            'saas_addon_id' => $addonId, 'quantity' => 1, 'status' => 'active', 'starts_at' => now(),
        ]);
    }

    private function seedCount(): int
    {
        return count(json_decode((string) file_get_contents(rtrim((string) config('hub.seeds_path'), '/\\').'/proposal_clauses.json'), true)['clauses']);
    }

    public function test_without_the_feature_the_library_is_403_and_with_it_by_plan_or_addon_is_200(): void
    {
        [$admin] = $this->makeTenant([]);
        $this->actAs($admin);
        $this->assertProblem($this->getJson('/api/v1/admin/proposal-clauses'), 403, 'feature_not_in_plan');
        $this->assertProblem($this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'includes', 'body' => 'X']), 403, 'feature_not_in_plan');

        [$byPlan] = $this->makeTenant(['custom_projects']);
        $this->actAs($byPlan);
        $this->getJson('/api/v1/admin/proposal-clauses')->assertOk();

        [$byAddon, $account] = $this->makeTenant([]);
        $this->grantAddon($account->id, 'custom_projects');
        $this->actAs($byAddon);
        $this->getJson('/api/v1/admin/proposal-clauses')->assertOk();
    }

    public function test_lazy_seed_loads_the_json_once(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $first = $this->getJson('/api/v1/admin/proposal-clauses?page[size]=100')->assertOk();
        $this->assertCount($this->seedCount(), $first->json('data'));
        $this->assertSame('includes', $first->json('data.0.kind'));
        $this->assertTrue($first->json('data.0.is_active'));
        $this->assertIsArray($first->json('data.0.tags'));
        $this->getJson('/api/v1/admin/proposal-clauses?page[size]=100')->assertOk()->assertJsonCount($this->seedCount(), 'data');
        $this->assertSame($this->seedCount(), DB::table('proposal_clauses')->where('organization_id', $admin->organization_id)->count());
    }

    public function test_crud_and_filter_by_kind(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $this->getJson('/api/v1/admin/proposal-clauses')->assertOk();
        $created = $this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'condition', 'title' => 'Pago', 'body' => 'Pago a 15 días.', 'tags' => ['pago', 'a "b"'], 'is_active' => true])
            ->assertCreated()->assertJsonPath('data.kind', 'condition')->assertJsonPath('data.tags', ['pago', 'a "b"'])->json('data');

        $this->patchJson('/api/v1/admin/proposal-clauses/'.$created['id'], ['version' => $created['version'], 'body' => 'Pago a 30 días.', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.body', 'Pago a 30 días.')->assertJsonPath('data.is_active', false)->assertJsonPath('data.version', 2);
        $this->assertProblem($this->patchJson('/api/v1/admin/proposal-clauses/'.$created['id'], ['version' => 1, 'body' => 'x']), 409, 'version_conflict');

        $this->getJson('/api/v1/admin/proposal-clauses?filter[kind]=condition&page[size]=100')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/proposal-clauses?filter[kind]=condition&filter[is_active]=0')->assertOk()->assertJsonCount(1, 'data');

        $this->assertProblem($this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'warranty', 'body' => 'x']), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'includes']), 422, 'validation_failed');

        $this->deleteJson('/api/v1/admin/proposal-clauses/'.$created['id'])->assertNoContent();
        $this->assertDatabaseMissing('proposal_clauses', ['id' => $created['id']]);
    }

    public function test_after_the_feature_is_removed_the_library_is_read_only(): void
    {
        [$admin, $account] = $this->makeTenant([]);
        $this->grantAddon($account->id, 'custom_projects');
        $this->actAs($admin);
        $id = $this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'includes', 'body' => 'A'])->assertCreated()->json('data.id');

        DB::table('tenant_addons')->where('tenant_account_id', $account->id)->update(['starts_at' => now()->subDays(3), 'ends_at' => now()->subDay()]);

        $this->getJson('/api/v1/admin/proposal-clauses')->assertOk()->assertJsonCount(1, 'data');
        $this->assertProblem($this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'includes', 'body' => 'B']), 403, 'feature_not_in_plan');
        $this->assertProblem($this->patchJson('/api/v1/admin/proposal-clauses/'.$id, ['body' => 'C']), 403, 'feature_not_in_plan');
        $this->assertProblem($this->deleteJson('/api/v1/admin/proposal-clauses/'.$id), 403, 'feature_not_in_plan');
    }

    public function test_organizations_cannot_see_or_edit_each_others_clauses(): void
    {
        [$adminA] = $this->makeTenant();
        $this->actAs($adminA);
        $id = $this->postJson('/api/v1/admin/proposal-clauses', ['kind' => 'includes', 'body' => 'Solo de A'])->assertCreated()->json('data.id');

        [$adminB] = $this->makeTenant();
        $this->actAs($adminB);
        $list = $this->getJson('/api/v1/admin/proposal-clauses?page[size]=100')->assertOk();
        $this->assertNotContains($id, array_column($list->json('data'), 'id'));
        $this->assertNotContains('Solo de A', array_column($list->json('data'), 'body'));
        $this->patchJson('/api/v1/admin/proposal-clauses/'.$id, ['body' => 'X'])->assertNotFound();
        $this->deleteJson('/api/v1/admin/proposal-clauses/'.$id)->assertNotFound();
        $this->assertSame('Solo de A', DB::table('proposal_clauses')->where('id', $id)->value('body'));
    }
}
