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
 * Propuestas de proyecto, Tramo 3 (§30): escenarios (informan, no suman) y soporte por propuesta.
 */
final class ProjectScenariosTest extends IdentityTestCase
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
    private function payload(array $party, array $extra = []): array
    {
        return $extra + [
            'brand_id' => $party['brand'], 'customer_id' => $party['customer'], 'currency' => 'PEN', 'project_name' => 'Respaldo a medida',
            'phases' => [
                ['name' => 'Diseño', 'amount_minor' => 300000, 'activation' => 'always'],
                ['name' => 'Implementación', 'amount_minor' => 500000, 'activation' => 'always'],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function scenarios(): array
    {
        return [
            ['name' => 'Respaldo diario', 'mechanism' => 'Tolera perder hasta 24 horas de datos', 'service_amount' => ['amount_minor' => 100000, 'currency' => 'PEN'],
                'provider_estimate_min' => ['amount_minor' => 2000, 'currency' => 'USD'], 'provider_estimate_max' => ['amount_minor' => 3500, 'currency' => 'USD'],
                'provider_period' => 'monthly', 'note' => 'Más económico', 'is_recommended' => false],
            ['name' => 'Replicación continua', 'mechanism' => 'No tolera perder datos', 'service_amount' => ['amount_minor' => 250000, 'currency' => 'PEN'],
                'provider_estimate_min' => ['amount_minor' => 9000, 'currency' => 'USD'], 'provider_estimate_max' => ['amount_minor' => 15000, 'currency' => 'USD'],
                'provider_period' => 'monthly', 'is_recommended' => true],
        ];
    }

    private function create(array $party, array $extra = [])
    {
        return $this->postJson('/api/v1/admin/project-quotes', $this->payload($party, $extra), $this->key());
    }

    public function test_scenarios_are_stored_with_one_recommended_and_do_not_change_the_total(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $party = $this->party();
        $plain = $this->create($party)->assertCreated()->json('data');
        $quote = $this->create($party, ['scenarios' => $this->scenarios()])->assertCreated()->json('data');

        $v = $quote['current_version_data'];
        $this->assertSame(800000, $v['one_time_total_minor']);
        $this->assertSame(800000, $v['total_minor']);
        $this->assertSame($plain['current_version_data']['one_time_total_minor'], $v['one_time_total_minor']);
        $this->assertSame(['Respaldo diario', 'Replicación continua'], array_column($v['scenarios'], 'name'));
        $this->assertSame([false, true], array_column($v['scenarios'], 'is_recommended'));
        $this->assertSame(['amount_minor' => 250000, 'currency' => 'PEN'], $v['scenarios'][1]['service_amount']);
        $this->assertSame(['amount_minor' => 15000, 'currency' => 'USD'], $v['scenarios'][1]['provider_estimate_max']);
        $this->assertSame('monthly', $v['scenarios'][1]['provider_period']);
        $this->assertSame([], $plain['current_version_data']['scenarios']);
    }

    public function test_two_recommended_scenarios_or_a_bad_range_return_422(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $party = $this->party();
        $two = $this->scenarios();
        $two[0]['is_recommended'] = true;
        $this->assertProblem($this->create($party, ['scenarios' => $two]), 422, 'validation_failed');

        $inverted = $this->scenarios();
        $inverted[0]['provider_estimate_min']['amount_minor'] = 9999;
        $this->assertProblem($this->create($party, ['scenarios' => $inverted]), 422, 'validation_failed');

        $noName = $this->scenarios();
        unset($noName[0]['name']);
        $this->assertProblem($this->create($party, ['scenarios' => $noName]), 422, 'validation_failed');

        $badPeriod = $this->scenarios();
        $badPeriod[0]['provider_period'] = 'weekly';
        $this->assertProblem($this->create($party, ['scenarios' => $badPeriod]), 422, 'validation_failed');

        $negative = $this->scenarios();
        $negative[0]['service_amount']['amount_minor'] = -1;
        $this->assertProblem($this->create($party, ['scenarios' => $negative]), 422, 'validation_failed');

        $mixed = $this->scenarios();
        $mixed[0]['provider_estimate_max']['currency'] = 'EUR';
        $this->assertProblem($this->create($party, ['scenarios' => $mixed]), 422, 'validation_failed');
        $this->assertSame(0, DB::table('quote_scenarios')->count());
    }

    public function test_support_takes_the_settings_default_and_can_be_overridden_per_proposal(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $party = $this->party();
        $default = $this->create($party)->assertCreated()->json('data.current_version_data');
        $this->assertSame(7, $default['support_days_per_phase']);
        $this->assertSame(3, $default['golive_support_months']);

        $own = $this->create($party, ['support_days_per_phase' => 15, 'golive_support_months' => 0])->assertCreated()->json('data');
        $this->assertSame(15, $own['current_version_data']['support_days_per_phase']);
        $this->assertSame(0, $own['current_version_data']['golive_support_months']);

        $this->assertProblem($this->create($party, ['support_days_per_phase' => -1]), 422, 'validation_failed');
        $this->assertProblem($this->create($party, ['golive_support_months' => 'x']), 422, 'validation_failed');

        // Versionado: se arrastra si el PATCH no lo trae y se sobrescribe si lo trae.
        $v2 = $this->patchJson('/api/v1/admin/project-quotes/'.$own['id'], ['version' => $own['version'], 'project_name' => 'Otro'])->assertOk()->json('data');
        $this->assertSame(15, $v2['current_version_data']['support_days_per_phase']);
        $v3 = $this->patchJson('/api/v1/admin/project-quotes/'.$own['id'], ['version' => $v2['version'], 'support_days_per_phase' => 10])->assertOk()->json('data');
        $this->assertSame(10, $v3['current_version_data']['support_days_per_phase']);
        $this->assertSame(0, $v3['current_version_data']['golive_support_months']);
    }

    public function test_versioning_copies_scenarios_and_carries_them_when_the_patch_omits_them(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->create($this->party(), ['scenarios' => $this->scenarios()])->assertCreated()->json('data');

        $v2 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $quote['version'], 'project_name' => 'Otro'])->assertOk()->json('data');
        $this->assertSame(2, $v2['current_version']);
        $this->assertSame(array_column($quote['current_version_data']['scenarios'], 'name'), array_column($v2['current_version_data']['scenarios'], 'name'));
        $this->assertSame([false, true], array_column($v2['current_version_data']['scenarios'], 'is_recommended'));
        $this->assertSame(['amount_minor' => 3500, 'currency' => 'USD'], $v2['current_version_data']['scenarios'][0]['provider_estimate_max']);
        $this->assertSame(4, DB::table('quote_scenarios')->count());

        $v3 = $this->patchJson('/api/v1/admin/project-quotes/'.$quote['id'], ['version' => $v2['version'], 'scenarios' => [
            ['name' => 'Único', 'service_amount' => ['amount_minor' => 1, 'currency' => 'PEN']],
        ]])->assertOk()->json('data');
        $this->assertSame(['Único'], array_column($v3['current_version_data']['scenarios'], 'name'));
        $this->assertSame(800000, $v3['current_version_data']['total_minor']);
        $this->assertSame(5, DB::table('quote_scenarios')->count());
        // Las versiones anteriores conservan los suyos.
        $this->assertSame(2, DB::table('quote_scenarios')->where('quote_version_id', $quote['current_version_data']['id'])->count());
    }

    public function test_document_shows_scenarios_support_and_marks_provider_usage_as_not_in_total(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAs($admin);
        $quote = $this->create($this->party(), ['scenarios' => $this->scenarios()])->assertCreated()->json('data');
        $html = $this->get('/api/v1/admin/project-quotes/'.$quote['id'].'/document')->assertOk()->getContent();
        $this->assertStringContainsString('Replicación continua', $html);
        $this->assertStringContainsString('Recomendado', $html);
        $this->assertStringContainsString('Lo factura el proveedor; no está incluido en el total.', $html);
        $this->assertStringContainsString('7 días de soporte', $html);
        $this->assertStringContainsString('3 meses de soporte', $html);
        $this->assertStringContainsString('8,000.00', $html);
    }

    public function test_without_the_feature_scenarios_cannot_be_created_and_organizations_are_isolated(): void
    {
        [$none] = $this->makeTenant([]);
        $this->actAs($none);
        $this->postJson('/api/v1/admin/project-quotes', ['scenarios' => $this->scenarios()], $this->key())->assertForbidden();

        [$adminA] = $this->makeTenant();
        $this->actAs($adminA);
        $quote = $this->create($this->party(), ['scenarios' => $this->scenarios()])->assertCreated()->json('data');

        [$adminB] = $this->makeTenant();
        $this->actAs($adminB);
        $this->getJson('/api/v1/admin/project-quotes/'.$quote['id'])->assertNotFound();
        $this->assertSame(0, DB::table('quote_scenarios')->where('organization_id', $adminB->organization_id)->count());
        $this->assertSame(2, DB::table('quote_scenarios')->where('organization_id', $adminA->organization_id)->count());
    }
}
