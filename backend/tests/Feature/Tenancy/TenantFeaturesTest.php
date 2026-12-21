<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\PlanLimits;
use App\Shared\Organization\TenantFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * W3 / RN-TEN-013 y RN-TEN-022: funciones efectivas por organización y límite de
 * marcas del plan. La operadora tiene todas; el inquilino, las de su plan más las
 * concedidas por complemento activo.
 */
final class TenantFeaturesTest extends IdentityTestCase
{
    private function operatorId(): string
    {
        return (string) DB::table('organizations')->where('is_operator', true)->value('id');
    }

    private function makeTenant(array $planFeatures, array $planLimits = []): array
    {
        $operatorId = $this->operatorId();
        $tenantId = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $tenantId, 'name' => 'Inquilino', 'slug' => 'inq-'.substr($tenantId, 0, 8), 'kind' => 'tenant']);

        $planId = (string) Str::uuid();
        DB::table('saas_plans')->insert(array_merge([
            'id' => $planId, 'organization_id' => $operatorId, 'code' => 'plan-'.substr($planId, 0, 8),
            'name' => 'Plan', 'features' => json_encode($planFeatures), 'status' => 'active',
        ], $planLimits));

        $accountId = (string) Str::uuid();
        DB::table('tenant_accounts')->insert([
            'id' => $accountId, 'organization_id' => $operatorId, 'tenant_organization_id' => $tenantId,
            'legal_name' => 'Inquilino SAC', 'country' => 'PE', 'contact_name' => 'Admin',
            'contact_email' => 'admin@inq.test', 'subdomain' => 'inq'.substr($tenantId, 0, 6),
            'saas_plan_id' => $planId, 'billing_cycle' => 'monthly', 'status' => 'active', 'activated_at' => now(),
        ]);

        return [$tenantId, $accountId];
    }

    private function grantAddon(string $accountId, string $featureCode): void
    {
        $operatorId = $this->operatorId();
        $addonId = (string) Str::uuid();
        DB::table('saas_addons')->insert([
            'id' => $addonId, 'organization_id' => $operatorId, 'code' => 'feat-'.substr($addonId, 0, 8),
            'name' => 'Función', 'kind' => 'feature', 'feature_code' => $featureCode,
            'price_minor' => 0, 'currency' => 'USD', 'billing_period' => 'one_time', 'status' => 'active',
        ]);
        DB::table('tenant_addons')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $operatorId, 'tenant_account_id' => $accountId,
            'saas_addon_id' => $addonId, 'quantity' => 1, 'status' => 'active', 'starts_at' => now(),
        ]);
    }

    public function test_catalog_splits_available_from_unimplemented(): void
    {
        // ALL = implementadas ∪ reservadas; ninguna reservada es asignable.
        $this->assertSame(
            [...TenantFeatures::AVAILABLE, ...TenantFeatures::UNAVAILABLE],
            TenantFeatures::ALL,
        );
        foreach (TenantFeatures::UNAVAILABLE as $code) {
            $this->assertNotContains($code, TenantFeatures::AVAILABLE, "{$code} no debería ser asignable todavía");
        }
        $this->assertContains('kpi_dashboard', TenantFeatures::AVAILABLE);
    }

    public function test_operator_has_all_features(): void
    {
        $features = app(TenantFeatures::class);
        $this->assertSame(TenantFeatures::ALL, $features->effective($this->operatorId()));
        $this->assertTrue($features->has($this->operatorId(), 'vault'));
    }

    public function test_tenant_effective_features_are_its_plan_features(): void
    {
        [$tenantId] = $this->makeTenant(['vault', 'kpi_dashboard']);
        $features = app(TenantFeatures::class);

        $this->assertEqualsCanonicalizing(['vault', 'kpi_dashboard'], $features->effective($tenantId));
        $this->assertTrue($features->has($tenantId, 'vault'));
        $this->assertFalse($features->has($tenantId, 'wordpress_connector'));
    }

    public function test_active_addon_grants_a_feature_outside_the_plan(): void
    {
        [$tenantId, $accountId] = $this->makeTenant(['kpi_dashboard']);
        $features = app(TenantFeatures::class);
        $this->assertFalse($features->has($tenantId, 'vault'));

        $this->grantAddon($accountId, 'vault');
        $this->assertTrue($features->has($tenantId, 'vault'));
    }

    public function test_ended_addon_does_not_grant_the_feature(): void
    {
        [$tenantId, $accountId] = $this->makeTenant(['kpi_dashboard']);
        $this->grantAddon($accountId, 'vault');
        DB::table('tenant_addons')->where('tenant_account_id', $accountId)->update(['status' => 'ended', 'ends_at' => now()]);

        $this->assertFalse(app(TenantFeatures::class)->has($tenantId, 'vault'));
    }

    public function test_assert_has_throws_403_feature_not_in_plan_for_tenant_without_it(): void
    {
        [$tenantId] = $this->makeTenant(['kpi_dashboard']);
        app(\App\Shared\Organization\CurrentOrganization::class)->set($tenantId);

        try {
            app(TenantFeatures::class)->assertHas('vault');
            $this->fail('Se esperaba ProblemException');
        } catch (ProblemException $e) {
            $this->assertSame(403, $e->status);
            $this->assertSame('feature_not_in_plan', $e->problemCode);
        }
    }

    public function test_brand_limit_from_plan_is_enforced(): void
    {
        // Plan con tope de 1 marca.
        [$tenantId] = $this->makeTenant(['kpi_dashboard'], ['max_brands' => 1]);
        $limits = app(PlanLimits::class);
        $this->assertSame(1, $limits->limits($tenantId)['brands']);

        // Sin marcas aún: permite agregar la primera.
        $limits->assertCanAdd('brands', 1, $tenantId);

        // Con una marca ya existente, agregar otra supera el tope → 422.
        $legalId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $legalId, 'organization_id' => $tenantId, 'legal_name' => 'Inquilino SAC',
            'tax_id_type' => 'ruc', 'tax_id' => '20000000001', 'country' => 'PE', 'currency' => 'PEN',
        ]);
        DB::table('brands')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $tenantId, 'code' => 'b1', 'name' => 'Marca 1',
            'default_legal_entity_id' => $legalId, 'status' => 'active', 'locale' => 'es',
        ]);

        try {
            $limits->assertCanAdd('brands', 1, $tenantId);
            $this->fail('Se esperaba plan_limit_reached');
        } catch (ProblemException $e) {
            $this->assertSame(422, $e->status);
            $this->assertSame('plan_limit_reached', $e->problemCode);
        }
    }
}
