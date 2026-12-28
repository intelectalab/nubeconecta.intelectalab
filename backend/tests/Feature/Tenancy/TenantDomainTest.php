<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Events\TenantDomainActivated;
use App\Modules\Tenancy\Events\TenantDomainFailed;
use App\Modules\Tenancy\Jobs\CheckTenantDomains;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Services\TenantDomainVerifier;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Modules\Tenancy\Support\DnsResolver;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
        $cname = $records->firstWhere('type', 'CNAME');
        $txt = $records->firstWhere('type', 'TXT');
        $this->assertSame($account->subdomain.'.nubeconecta.com', $cname['value']);
        // El CNAME va en el hostname; el TXT en `_nubeconecta-verify.<hostname>` para que
        // ambos puedan convivir en cualquier proveedor de DNS (RFC: CNAME no admite vecinos).
        $this->assertSame('www.sumarca.pe', $cname['name']);
        $this->assertSame('_nubeconecta-verify.www.sumarca.pe', $txt['name']);
        $this->assertStringStartsWith('nubeconecta-verify=', $txt['value']);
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
        [$adminA] = $this->makeTenant();
        $this->actAsTenant($adminA);
        $idA = $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => 'solo-a.pe', 'kind' => 'custom_portal'])->json('data.id');

        [$adminB] = $this->makeTenant();
        $this->actAsTenant($adminB);
        $this->getJson('/api/v1/admin/tenancy/tenant-domains')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/admin/tenancy/tenant-domains/'.$idA)->assertNotFound();

        // El de A sigue vivo.
        $this->assertDatabaseHas('tenant_domains', ['id' => $idA, 'status' => 'pending_dns']);
    }

    // --- Tramo 2: verificación DNS -------------------------------------------------

    /** Sustituye el resolvedor DNS por un doble determinista (mismos registros para cualquier host). */
    private function fakeDns(array $txt, ?string $cname): void
    {
        $this->app->instance(DnsResolver::class, new class($txt, $cname) implements DnsResolver {
            /** @param list<string> $txt */
            public function __construct(private array $txt, private ?string $cname) {}

            public function txtRecords(string $host): array
            {
                return $this->txt;
            }

            public function cnameTarget(string $host): ?string
            {
                return $this->cname;
            }
        });
        $this->app->forgetScopedInstances();
    }

    /** @return array{0:string,1:string,2:string} id, valor CNAME, valor TXT del dominio recién creado */
    private function createDomain(string $hostname = 'www.marca.pe'): array
    {
        $data = $this->postJson('/api/v1/admin/tenancy/tenant-domains', ['hostname' => $hostname, 'kind' => 'custom_portal'])->assertCreated()->json('data');
        $records = collect($data['dns_records']);

        return [$data['id'], $records->firstWhere('type', 'CNAME')['value'], $records->firstWhere('type', 'TXT')['value']];
    }

    public function test_verify_activates_when_txt_and_cname_match(): void
    {
        Event::fake([TenantDomainActivated::class, TenantDomainFailed::class]);
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);
        [$id, $cname, $txt] = $this->createDomain();

        $this->fakeDns([$txt], $cname);
        $data = $this->postJson('/api/v1/admin/tenancy/tenant-domains/'.$id.'/verify')->assertOk()->json('data');

        $this->assertSame('active', $data['status']);
        $this->assertSame('issued', $data['ssl_status']);
        $this->assertNotNull($data['verified_at']);
        $this->assertDatabaseHas('tenant_domains', ['id' => $id, 'status' => 'active', 'ssl_status' => 'issued']);
        Event::assertDispatched(TenantDomainActivated::class);
    }

    public function test_verify_stays_verifying_when_dns_does_not_match_yet(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);
        [$id] = $this->createDomain();

        $this->fakeDns([], null); // aún sin registros
        $data = $this->postJson('/api/v1/admin/tenancy/tenant-domains/'.$id.'/verify')->assertOk()->json('data');

        $this->assertSame('verifying', $data['status']);
        $this->assertSame('pending', $data['ssl_status']);
    }

    public function test_verify_fails_after_the_deadline(): void
    {
        Event::fake([TenantDomainActivated::class, TenantDomainFailed::class]);
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);
        [$id] = $this->createDomain();
        // Alta más antigua que tenancy.domains.verification_max_hours (72 por defecto).
        DB::table('tenant_domains')->where('id', $id)->update(['created_at' => now()->subHours(100)]);

        $this->fakeDns([], null);
        $data = $this->postJson('/api/v1/admin/tenancy/tenant-domains/'.$id.'/verify')->assertOk()->json('data');

        $this->assertSame('failed', $data['status']);
        $this->assertNotNull($data['failure_reason']);
        Event::assertDispatched(TenantDomainFailed::class);
    }

    public function test_scheduled_job_verifies_due_domains(): void
    {
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);
        [$id, $cname, $txt] = $this->createDomain('portal.marca.pe');

        $this->fakeDns([$txt], $cname);
        $counts = app(CheckTenantDomains::class)->handle(app(TenantDomainVerifier::class), app(SettingsReader::class));

        $this->assertGreaterThanOrEqual(1, $counts['evaluated']);
        $this->assertDatabaseHas('tenant_domains', ['id' => $id, 'status' => 'active', 'ssl_status' => 'issued']);
    }

    // --- Tramo 3: TLS bajo demanda (ask) + enrutado por host ----------------------

    /** Crea un dominio propio ya ACTIVO (verificado + certificado emitido) para la cuenta. */
    private function makeActiveDomain(TenantAccount $account, string $hostname, string $kind): TenantDomain
    {
        app(CurrentOrganization::class)->set((string) $account->tenant_organization_id);
        $domain = TenantDomain::query()->create([
            'tenant_account_id' => $account->id, 'hostname' => $hostname, 'kind' => $kind,
            'status' => 'active', 'verification_token' => Str::random(40),
            'dns_target' => $account->subdomain.'.nubeconecta.com', 'ssl_status' => 'issued', 'verified_at' => now(),
        ]);
        app(CurrentOrganization::class)->set($this->operatorOrg);

        return $domain;
    }

    public function test_tls_check_approves_an_active_custom_domain(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        [, $account] = $this->makeTenant();
        $this->makeActiveDomain($account, 'www.sumarca.pe', 'custom_portal');

        $this->get('/internal/tls-check?domain=www.sumarca.pe')->assertNoContent(204);
    }

    public function test_tls_check_rejects_an_unverified_or_unknown_custom_domain(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);
        $this->createDomain('pendiente.pe'); // queda pending_dns, sin certificado

        $this->get('/internal/tls-check?domain=pendiente.pe')->assertNoContent(404);
        $this->get('/internal/tls-check?domain=desconocido.pe')->assertNoContent(404);
    }

    public function test_tls_check_rejects_a_custom_domain_of_a_suspended_tenant(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        [, $account] = $this->makeTenant();
        $this->makeActiveDomain($account, 'www.suspendido.pe', 'custom_portal');
        DB::table('organizations')->where('id', $account->tenant_organization_id)->update(['status' => 'suspended']);

        $this->get('/internal/tls-check?domain=www.suspendido.pe')->assertNoContent(404);
    }

    public function test_custom_panel_host_redirects_to_the_panel(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        [, $account] = $this->makeTenant();
        $this->makeActiveDomain($account, 'gestion.sumarca.pe', 'custom_panel');

        $this->get('http://gestion.sumarca.pe/')->assertRedirect('/admin/');
    }

    public function test_custom_portal_host_redirects_to_the_portal(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        [, $account] = $this->makeTenant();
        $this->makeActiveDomain($account, 'clientes.sumarca.pe', 'custom_portal');

        $this->get('http://clientes.sumarca.pe/')->assertRedirect('/portal/');
    }

    public function test_an_inactive_custom_domain_host_is_not_routed_to_panel_or_portal(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        [$admin] = $this->makeTenant();
        $this->actAsTenant($admin);
        $this->createDomain('noverificado.pe'); // pending_dns

        $res = $this->get('http://noverificado.pe/');
        $res->assertDontSee('/portal/');
        $this->assertNotSame('/admin/', $res->headers->get('Location'));
        $this->assertNotSame('/portal/', $res->headers->get('Location'));
    }
}
