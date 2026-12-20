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
 * Propuestas de proyecto, Tramo 5 (§30, RN-SAL-014): aceptar crea el proyecto de Work con un hito por fase.
 */
final class ProjectAcceptanceTest extends IdentityTestCase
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

    /** Marca y cliente de la organización de la sesión (por la API, como en QuotesTest). @return array{brand:string,customer:string} */
    private function party(): array
    {
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad '.Str::random(5).' SAC', 'tax_id' => '20'.random_int(100000000, 999999999)])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'b'.strtolower(Str::random(6)), 'name' => 'Marca', 'portal_domain' => strtolower(Str::random(8)).'.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $customer = $this->postJson('/api/v1/admin/customers', ['type' => 'company', 'legal_name' => 'Cliente Proyecto SAC', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand])->assertCreated()->json('data.id');

        return ['brand' => $brand, 'customer' => $customer];
    }

    /** @return array<string, mixed> */
    /** @return array<string, mixed> */
    private function payload(array $party, array $extra = []): array
    {
        return $extra + [
            'brand_id' => $party['brand'], 'customer_id' => $party['customer'], 'currency' => 'PEN', 'project_name' => 'Respaldo a medida',
            'phases' => [
                ['name' => 'Diseño', 'amount_minor' => 300000, 'hours' => 40, 'activation' => 'always'],
                ['name' => 'Protección de borde', 'amount_minor' => 150000, 'hours' => 12, 'activation' => 'on_trigger', 'trigger_description' => 'Tráfico sobre el umbral'],
                ['name' => 'Implementación', 'amount_minor' => 500000, 'activation' => 'always'],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function scenarios(): array
    {
        return [
            ['name' => 'Respaldo diario', 'service_amount' => ['amount_minor' => 100000, 'currency' => 'PEN'], 'is_recommended' => false],
            ['name' => 'Replicación continua', 'service_amount' => ['amount_minor' => 250000, 'currency' => 'PEN'], 'is_recommended' => true],
        ];
    }

    /** Crea y envía una propuesta; devuelve su JSON. @return array<string, mixed> */
    private function sent(array $party, array $extra = []): array
    {
        $quote = $this->postJson('/api/v1/admin/project-quotes', $this->payload($party, $extra), $this->key())->assertCreated()->json('data');

        return $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/send', ['version' => $quote['version']])->assertOk()->json('data');
    }

    public function test_accepting_creates_the_work_project_with_one_milestone_per_phase(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->sent($this->party());

        $accepted = $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertOk()->json('data');
        $this->assertSame('accepted', $accepted['status']);

        $project = DB::table('work_projects')->where('quote_id', $quote['id'])->first();
        $this->assertNotNull($project);
        $this->assertSame('Respaldo a medida', $project->name);
        $this->assertSame($quote['number'], $project->code);
        $this->assertSame('52.00', (string) $project->hours_budget);

        $ms = DB::table('work_milestones')->where('work_project_id', $project->id)->orderBy('sort_order')->get();
        $this->assertSame(['Diseño', 'Protección de borde', 'Implementación'], $ms->pluck('name')->all());
        $this->assertSame([300000, 150000, 500000], $ms->pluck('amount_minor')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(['active', 'pending', 'pending'], $ms->pluck('status')->all());
        $this->assertSame(['always', 'on_trigger', 'always'], $ms->pluck('activation')->all());
        $this->assertSame('40.00', (string) $ms[0]->hours_budget);
        $this->assertNotNull($ms[0]->quote_phase_id);
        $this->assertNull($ms[1]->activated_at);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'quote.project_created')->count());
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_accepting_twice_does_not_duplicate_project_or_milestones(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->sent($this->party());
        $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertOk();
        $again = $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version'] + 1]);
        $this->assertContains($again->status(), [409, 422]);

        $this->assertSame(1, DB::table('work_projects')->where('quote_id', $quote['id'])->count());
        $this->assertSame(3, DB::table('work_milestones')->count());
    }

    public function test_planner_is_idempotent_by_quote(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->sent($this->party());
        $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertOk();
        $planner = app(\App\Modules\Work\Contracts\ProjectMilestonePlanner::class);
        $result = $planner->planFromQuote([
            'quote_id' => $quote['id'], 'code' => 'X', 'name' => 'X', 'customer_id' => null, 'owner_id' => null,
            'support_days_per_phase' => null, 'golive_support_months' => null, 'phases' => [],
        ]);
        $this->assertFalse($result['created']);
        $this->assertSame(3, $result['milestone_count']);
        $this->assertSame(1, DB::table('work_projects')->where('quote_id', $quote['id'])->count());
    }

    public function test_scenario_is_required_when_the_version_has_scenarios_and_is_stored(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->sent($this->party(), ['scenarios' => $this->scenarios()]);
        $scenarioId = $quote['current_version_data']['scenarios'][1]['id'];

        $this->assertProblem($this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version']]), 422, 'validation_failed');
        $this->assertProblem($this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version'], 'scenario_id' => (string) Str::uuid()]), 422, 'validation_failed');
        $this->assertSame(0, DB::table('work_projects')->count());
        $this->assertSame('sent', DB::table('quotes')->where('id', $quote['id'])->value('status'));

        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/accept', ['version' => $quote['version'], 'scenario_id' => $scenarioId])->assertOk();
        $this->assertSame($scenarioId, DB::table('quotes')->where('id', $quote['id'])->value('accepted_scenario_id'));
        $this->assertSame(1, DB::table('work_projects')->count());
    }

    public function test_a_draft_proposal_cannot_be_accepted(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->postJson('/api/v1/admin/project-quotes', $this->payload($this->party()), $this->key())->assertCreated()->json('data');
        $this->assertProblem($this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/accept', ['version' => $quote['version']]), 422, 'validation_failed');
        $this->assertSame(0, DB::table('work_projects')->count());
        $this->assertSame(0, DB::table('work_milestones')->count());
    }

    public function test_accepting_without_permission_returns_403(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->sent($this->party());
        $this->actAs($this->makeUser(['support'], self::PASSWORD, mfa: true));
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertForbidden();
        $this->assertSame(0, DB::table('work_projects')->count());
    }

    public function test_another_organization_cannot_accept_the_proposal(): void
    {
        [$adminA] = $this->makeTenant();
        $this->actAs($adminA);
        $quote = $this->sent($this->party());
        [$adminB] = $this->makeTenant();
        $this->actAs($adminB);
        $this->postJson('/api/v1/admin/quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertNotFound();
        $this->postJson('/api/v1/admin/project-quotes/'.$quote['id'].'/accept', ['version' => $quote['version']])->assertNotFound();
        $this->assertSame('sent', DB::table('quotes')->where('id', $quote['id'])->value('status'));
        $this->assertSame(0, DB::table('work_projects')->count());
    }
}
