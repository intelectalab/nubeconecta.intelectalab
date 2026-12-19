<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Http\Middleware\EnsureFrontendRequestsAreStatefulForTenants as Stateful;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantDomainService;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Modules\Tenancy\Support\TenantStatefulDomains;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * W6: Sanctum stateful dinámico. Los dominios propios ACTIVOS de inquilinos activos
 * usan sesión por cookie; el resto, no. Cerrado por defecto y mismo origen estricto.
 */
final class TenantStatefulDomainsTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private string $operatorOrg;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        $operator = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);
        $this->operatorOrg = (string) $operator->organization_id;
        TenantStatefulDomains::forget();
    }

    /** @return array{0:User,1:TenantAccount} */
    private function makeTenant(): array
    {
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $s = strtolower(Str::random(6));
        $plan = SaasPlan::query()->create([
            'code' => 'plan-'.$s, 'name' => 'Plan '.$s, 'price_minor' => 9900, 'currency' => 'PEN', 'features' => ['custom_portal_domain'],
        ]);
        $r = app(TenantProvisioner::class)->create([
            'name' => 'Hosting '.$s, 'slug' => 'hosting-'.$s, 'admin_name' => 'Admin '.$s,
            'admin_email' => 'admin-'.$s.'@hosting.test', 'saas_plan_id' => $plan->id, 'skip_account' => true,
        ]);
        $admin = $r['admin'];
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => null, 'mfa_method' => null, 'mfa_enabled_at' => null])->save();
        $admin->forceFill(['password_hash' => \Illuminate\Support\Facades\Hash::make(self::PASSWORD)])->save();
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $account = TenantAccount::query()->create([
            'tenant_organization_id' => $r['organization']->id, 'legal_name' => 'Hosting '.$s.' SAC', 'country' => 'PE',
            'contact_name' => 'A', 'contact_email' => 'admin-'.$s.'@hosting.test', 'subdomain' => 'hosting'.$s,
            'saas_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'status' => 'active', 'activated_at' => now(),
        ]);

        return [$admin->refresh(), $account->refresh()];
    }

    private function addDomain(TenantAccount $account, string $host, string $kind = 'custom_panel', string $status = 'active'): string
    {
        $id = (string) Str::uuid();
        DB::table('tenant_domains')->insert([
            'id' => $id, 'organization_id' => $account->tenant_organization_id, 'tenant_account_id' => $account->id,
            'hostname' => $host, 'kind' => $kind, 'status' => $status, 'verification_token' => 'tok',
            'dns_target' => 'x.nubeconecta.com',
            'verified_at' => $status === 'active' ? now() : null,
            'ssl_status' => $status === 'active' ? 'issued' : 'pending',
            'failure_reason' => $status === 'failed' ? 'x' : null,
        ]);
        TenantStatefulDomains::forget();

        return $id;
    }

    private function req(string $host, array $headers): Request
    {
        $r = Request::create('https://'.$host.'/api/v1/auth/login', 'POST');
        foreach ($headers as $k => $v) {
            $r->headers->set($k, $v);
        }

        return $r;
    }

    public function test_active_custom_domain_is_stateful_with_referer_origin_or_either_kind(): void
    {
        [, $acc] = $this->makeTenant();
        $this->addDomain($acc, 'panel.suempresa.com', 'custom_panel');
        $this->addDomain($acc, 'portal.suempresa.com', 'custom_portal');

        $this->assertTrue(Stateful::fromFrontend($this->req('panel.suempresa.com', ['referer' => 'https://panel.suempresa.com/login'])));
        $this->assertTrue(Stateful::fromFrontend($this->req('portal.suempresa.com', ['origin' => 'https://portal.suempresa.com'])));
        $this->assertTrue(Stateful::fromFrontend($this->req('PANEL.suempresa.com', ['origin' => 'https://Panel.SuEmpresa.com'])));
    }

    public function test_non_active_states_removed_and_unknown_hosts_are_not_stateful(): void
    {
        [, $acc] = $this->makeTenant();
        foreach (['pending_dns', 'verifying', 'failed', 'removed'] as $i => $st) {
            $h = "d{$i}.suempresa.com";
            $this->addDomain($acc, $h, 'custom_panel', $st);
            $this->assertFalse(Stateful::fromFrontend($this->req($h, ['referer' => "https://$h/"])), $st);
        }
        $this->assertFalse(Stateful::fromFrontend($this->req('nada.suempresa.com', ['referer' => 'https://nada.suempresa.com/'])));
    }

    public function test_suspended_or_deleted_organization_is_not_stateful(): void
    {
        [, $acc] = $this->makeTenant();
        $this->addDomain($acc, 'panel.suempresa.com');
        DB::table('organizations')->where('id', $acc->tenant_organization_id)->update(['status' => 'suspended']);
        TenantStatefulDomains::forget();
        $this->assertFalse(Stateful::fromFrontend($this->req('panel.suempresa.com', ['referer' => 'https://panel.suempresa.com/'])));

        DB::table('organizations')->where('id', $acc->tenant_organization_id)->update(['status' => 'active', 'deleted_at' => now()]);
        TenantStatefulDomains::forget();
        $this->assertFalse(Stateful::fromFrontend($this->req('panel.suempresa.com', ['referer' => 'https://panel.suempresa.com/'])));
    }

    public function test_manipulated_or_cross_origin_referers_are_rejected(): void
    {
        [, $acc] = $this->makeTenant();
        $this->addDomain($acc, 'panel.suempresa.com');
        $this->addDomain($acc, 'otro.suempresa.com');

        foreach ([
            'https://evil.com/?https://panel.suempresa.com',
            'https://panel.suempresa.com@evil.com/',
            'https://evil.com@panel.suempresa.com/',
            'javascript:alert(1)',
            '',
            'panel.suempresa.com',
            'https://panel.suempresa.com:pw@panel.suempresa.com/',
        ] as $ref) {
            $this->assertFalse(Stateful::fromFrontend($this->req('panel.suempresa.com', ['referer' => $ref])), $ref);
        }
        // Referer de un dominio activo A hacia un host B (aunque B también sea activo): no.
        $this->assertFalse(Stateful::fromFrontend($this->req('otro.suempresa.com', ['referer' => 'https://panel.suempresa.com/'])));
        $this->assertFalse(Stateful::fromFrontend($this->req('evil.com', ['referer' => 'https://panel.suempresa.com/'])));
        // Sin Referer ni Origin: no.
        $this->assertFalse(Stateful::fromFrontend($this->req('panel.suempresa.com', [])));
    }

    public function test_fixed_sanctum_domains_stay_stateful_without_touching_the_database(): void
    {
        config(['sanctum.stateful' => ['panel.nubeconecta.com', 'nubeconecta.com', '*.nubeconecta.com']]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertTrue(Stateful::fromFrontend($this->req('panel.nubeconecta.com', ['referer' => 'https://panel.nubeconecta.com/'])));
        $this->assertTrue(Stateful::fromFrontend($this->req('acme.nubeconecta.com', ['origin' => 'https://acme.nubeconecta.com'])));
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_login_on_active_custom_domain_sets_session_cookie_and_pending_does_not_but_never_500(): void
    {
        [$admin, $acc] = $this->makeTenant();
        $this->addDomain($acc, 'panel.suempresa.com');
        $this->addDomain($acc, 'pend.suempresa.com', 'custom_panel', 'pending_dns');
        $cookie = (string) config('session.cookie');

        $ok = $this->withHeaders(['Referer' => 'https://panel.suempresa.com/login', 'Origin' => 'https://panel.suempresa.com'])
            ->postJson('https://panel.suempresa.com/api/v1/auth/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $ok->assertOk()->assertJsonPath('data.user.email', $admin->email);
        $this->assertContains($cookie, array_map(fn ($c) => $c->getName(), $ok->baseResponse->headers->getCookies()));

        $this->flushSession();
        $pend = $this->withHeaders(['Referer' => 'https://pend.suempresa.com/login', 'Origin' => 'https://pend.suempresa.com'])
            ->postJson('https://pend.suempresa.com/api/v1/auth/login', ['email' => $admin->email, 'password' => self::PASSWORD]);
        $this->assertNotSame(500, $pend->getStatusCode());
        $this->assertNotContains($cookie, array_map(fn ($c) => $c->getName(), $pend->baseResponse->headers->getCookies()));
    }

    public function test_csrf_cookie_is_issued_on_active_custom_domain(): void
    {
        [, $acc] = $this->makeTenant();
        $this->addDomain($acc, 'panel.suempresa.com');

        $r = $this->withHeaders(['Referer' => 'https://panel.suempresa.com/'])->get('https://panel.suempresa.com/sanctum/csrf-cookie');
        $names = array_map(fn ($c) => $c->getName(), $r->baseResponse->headers->getCookies());
        $this->assertContains('XSRF-TOKEN', $names);
    }

    public function test_cache_is_invalidated_on_activation_removal_and_tenant_suspension(): void
    {
        [$admin, $acc] = $this->makeTenant();
        $id = $this->addDomain($acc, 'panel.suempresa.com');
        $ref = ['referer' => 'https://panel.suempresa.com/'];
        $this->assertTrue(Stateful::fromFrontend($this->req('panel.suempresa.com', $ref))); // llena la caché

        // Remover vía servicio → forget inmediato (la caché estaba llena).
        app(CurrentOrganization::class)->set((string) $acc->tenant_organization_id);
        app(TenantDomainService::class)->remove($acc, $id);
        $this->assertFalse(Stateful::fromFrontend($this->req('panel.suempresa.com', $ref)));

        // Nuevo dominio activo, caché llena, y se suspende el inquilino vía la acción única.
        $this->addDomain($acc, 'portal.suempresa.com', 'custom_portal');
        $this->assertTrue(Stateful::fromFrontend($this->req('portal.suempresa.com', ['referer' => 'https://portal.suempresa.com/'])));
        app(CurrentOrganization::class)->set($this->operatorOrg);
        $acc->forceFill(['status' => 'past_due', 'past_due_since' => now()])->save();
        app(TransitionTenantAccount::class)($acc->refresh(), 'suspended', ['reason' => 'test']);
        $this->assertFalse(Stateful::fromFrontend($this->req('portal.suempresa.com', ['referer' => 'https://portal.suempresa.com/'])));
    }

    public function test_store_request_rejects_platform_hosts(): void
    {
        foreach (['nubeconecta.com', 'acme.nubeconecta.com', 'panel.nubeconecta.com', 'www.nubeconecta.com'] as $h) {
            $v = validator(['hostname' => $h, 'kind' => 'custom_panel'], (new \App\Modules\Tenancy\Http\Requests\TenantDomainStoreRequest)->rules());
            $req = \App\Modules\Tenancy\Http\Requests\TenantDomainStoreRequest::create('/x', 'POST', ['hostname' => $h, 'kind' => 'custom_panel']);
            $req->setContainer(app())->setRedirector(app('redirect'));
            $this->assertTrue($v->passes());
            $req->withValidator($v);
            $this->assertTrue($v->fails(), $h);
        }
        $v = validator(['hostname' => 'panel.suempresa.com', 'kind' => 'custom_panel'], (new \App\Modules\Tenancy\Http\Requests\TenantDomainStoreRequest)->rules());
        (new \App\Modules\Tenancy\Http\Requests\TenantDomainStoreRequest(['hostname' => 'panel.suempresa.com']))->withValidator($v);
        $this->assertTrue($v->passes());
    }
}
