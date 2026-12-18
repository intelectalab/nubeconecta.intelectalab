<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Dominios propios del inquilino (M-TEN, W6; RN-TEN-014). Autoservicio del inquilino:
 * alta con TXT+CNAME, cupo del plan, unicidad global (409), función del plan y
 * aislamiento entre inquilinos. La verificación DNS y el certificado van en otro tramo.
 */
final class TenantDomainTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private string $operatorOrg;

    protected function setUp(): void
    {
        parent::setUp();
        $operator = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        $this->operatorOrg = (string) $operator->organization_id;
    }

    /** @param list<string> $features @return array{0:User,1:TenantAccount} */
    private function makeTenant(array $features = ['custom_portal_domain']): array
    {
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $suffix = strtolower(Str::random(6));
        $plan = SaasPlan::query()->create([
            'code' => 'plan-'.$suffix, 'name' => 'Plan '.$suffix, 'price_minor' => 9900, 'currency' => 'PEN',
            'features' => $features,
        ]);

        $result = app(TenantProvisioner::class)->create([
            'name' => 'Hosting '.$suffix, 'slug' => 'hosting-'.$suffix,
            'admin_name' => 'Admin '.$suffix, 'admin_email' => 'admin-'.$suffix.'@hosting.test',
            'saas_plan_id' => $plan->id, 'skip_account' => true,
        ]);
        $tenantOrg = $result['organization'];
        $admin = $result['admin'];
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => \App\Modules\Identity\Services\Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])->save();

        app(CurrentOrganization::class)->set($this->operatorOrg);
        $account = TenantAccount::query()->create([
            'tenant_organization_id' => $tenantOrg->id, 'legal_name' => 'Hosting '.$suffix.' SAC',
            'country' => 'PE', 'contact_name' => 'Admin '.$suffix, 'contact_email' => 'admin-'.$suffix.'@hosting.test',
            'subdomain' => 'hosting'.$suffix, 'saas_plan_id' => $plan->id, 'billing_cycle' => 'monthly',
            'status' => 'active', 'activated_at' => now(),
        ]);

        return [$admin->refresh(), $account->refresh()];
    }

    private function actAsTenant(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentOrganization::class)->set((string) $user->organization_id);
        $this->actingAs($user);
    }

    public function test_tenant_adds_a_custom_domain_and_gets_txt_and_cname(): void
    {
        [$admin, $account] = $this->makeTenant();
        $this->actAsTenant($admin);

        $data = $this->postJson('/api/v1/admin/tenancy/tenant-domains', [
            'hostname' => 'www.sumarca.pe', 'kind' => 'custom_portal',
        ])->assertCreated()->json('data');

        $this->assertSame('www.sumarca.pe', $data['hostname']);
        $this->assertSame('pending_dns', $data['status']);
        $records = collect($data['dns_records']);
        $this->assertSame($account->subdomain.'.nubeconecta.com', $records->firstWhere('type', 'CNAME')['value']);
        $this->assertStringStartsWith('nubeconecta-verify=', $records->firstWhere('type', 'TXT')['value']);
        $this->assertDatabaseHas('tenant_domains', [
            'id' => $data['id'], 'organization_id' => $account->tenant_organization_id,
            'hostname' => 'www.sumarca.pe', 'kind' => 'custom_portal', 'status' => 'pending_dns', 'ssl_status' => 'pending',
        ]);
    }

    public function test_adding_a_domain_without_the_feature_is_403(): void
    {
        [$admin] = $this->makeTenant(features: []);  // plan sin custom_portal_domain
        $this->actAsTenant($admin);

        $this->assertProblem(
            $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'www.sinfuncion.pe', 'kind' => 'custom_portal']),
            403, 'feature_not_in_plan',
        );
    }

    public function test_same_live_domain_in_another_account_is_409(): void
    {
        [$adminA] = $this->makeTenant();
        $this->actAsTenant($adminA);
        $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'shared.pe', 'kind' => 'custom_portal'])->assertCreated();

        [$adminB] = $this->makeTenant();
        $this->actAsTenant($adminB);
        $this->assertProblem(
            $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'shared.pe', 'kind' => 'custom_portal']),
            409, 'domain_in_use',
        );
    }

    public function test_plan_limit_on_custom_domains_is_422(): void
    {
        [$admin, $account] = $this->makeTenant();
        // Tope de 1 dominio propio para la ORG del inquilino (lo lee SettingsReader por org).
        DB::table('settings')->insert([
            'organization_id' => $account->tenant_organization_id, 'key' => 'tenancy.domains.max_custom_domains',
            'scope_type' => 'global', 'scope_id' => null, 'value' => json_encode(1),
        ]);
        $this->app->forgetScopedInstances();
        $this->actAsTenant($admin);

        $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'uno.pe', 'kind' => 'custom_portal'])->assertCreated();
        $this->assertProblem(
            $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'dos.pe', 'kind' => 'custom_portal']),
            422, 'max_custom_domains',
        );
    }

    public function test_remove_frees_the_hostname_and_protects_the_platform_subdomain(): void
    {
        [$admin, $account] = $this->makeTenant();
        $this->actAsTenant($admin);
        $id = $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'quitar.pe', 'kind' => 'custom_portal'])->json('data.id');

        $this->deleteJson('/api/v1/admin/tenancy/tenant-domains/'.$id)->assertNoContent();
        $this->assertDatabaseHas('tenant_domains', ['id' => $id, 'status' => 'removed']);
        // Liberado: se puede volver a agregar el mismo dominio.
        $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'quitar.pe', 'kind' => 'custom_portal'])->assertCreated();

        // El subdominio de plataforma no se puede quitar.
        app(CurrentOrganization::class)->set((string) $account->tenant_organization_id);
        $platform = TenantDomain::query()->create([
            'tenant_account_id' => $account->id, 'hostname' => $account->subdomain.'.nubeconecta.com',
            'kind' => 'platform_subdomain', 'status' => 'active', 'verification_token' => Str::random(40),
            'dns_target' => 'nubeconecta.com', 'ssl_status' => 'issued', 'verified_at' => now(),
        ]);
        $this->actAsTenant($admin);
        $this->assertProblem(
            $this->deleteJson('/api/v1/admin/tenancy/tenant-domains/'.$platform->id),
            422, 'platform_subdomain_protected',
        );
    }

    public function test_tenant_cannot_see_or_remove_another_tenants_domain(): void
    {
        [$adminA, $accountA] = $this->makeTenant();
        $this->actAsTenant($adminA);
        $idA = $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'solo-a.pe', 'kind' => 'custom_portal'])->json('data.id');

        [$adminB] = $this->makeTenant();
        $this->actAsTenant($adminB);
        $this->getJson('/api/v1/admin/tenancy/tenant-domains')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/admin/tenancy/tenant-domains/'.$idA)->assertNotFound();

        // El de A sigue vivo.
        $this->assertDatabaseHas('tenant_domains', ['id' => $idA, 'status' => 'pending_dns']);
    }
}
