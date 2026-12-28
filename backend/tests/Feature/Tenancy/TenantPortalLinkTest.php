<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Services\PortalCredentialService;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * W6 — marca blanca por dominio: el enlace del correo de invitación y de
 * restablecimiento del CLIENTE apunta al dominio propio de portal del inquilino
 * (`custom_portal` activo) y no al host global de plataforma. Si el inquilino no
 * tiene dominio propio, cae al host global. Nunca cruza entre inquilinos.
 */
final class TenantPortalLinkTest extends IdentityTestCase
{
    private string $operatorOrg;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.portal.url' => 'https://panel.nubeconecta.com/portal']);
        $operator = $this->makeUser(['superadmin']);
        $this->operatorOrg = (string) $operator->organization_id;
    }

    /** Crea un inquilino activo y devuelve su cuenta. */
    private function makeTenant(): TenantAccount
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
        app(CurrentOrganization::class)->set($this->operatorOrg);

        return TenantAccount::query()->create([
            'tenant_organization_id' => $r['organization']->id, 'legal_name' => 'Hosting '.$s.' SAC', 'country' => 'PE',
            'contact_name' => 'A', 'contact_email' => 'admin-'.$s.'@hosting.test', 'subdomain' => 'hosting'.$s,
            'saas_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'status' => 'active', 'activated_at' => now(),
        ])->refresh();
    }

    private function addPortalDomain(TenantAccount $account, string $host, string $status = 'active'): void
    {
        DB::table('tenant_domains')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $account->tenant_organization_id, 'tenant_account_id' => $account->id,
            'hostname' => $host, 'kind' => 'custom_portal', 'status' => $status, 'verification_token' => 'tok',
            'dns_target' => 'x.nubeconecta.com',
            'verified_at' => $status === 'active' ? now() : null,
            'ssl_status' => $status === 'active' ? 'issued' : 'pending',
        ]);
    }

    /** Un cliente del inquilino, usuario sin contraseña (invitación pendiente). */
    private function customerOf(TenantAccount $account): User
    {
        app(CurrentOrganization::class)->set((string) $account->tenant_organization_id);
        $user = User::factory()->state(['type' => 'customer', 'password_hash' => null])->create();
        app(CurrentOrganization::class)->set($this->operatorOrg);

        return $user->refresh();
    }

    public function test_invitation_link_uses_the_tenant_own_portal_domain(): void
    {
        $account = $this->makeTenant();
        $this->addPortalDomain($account, 'portal.suempresa.com');
        $user = $this->customerOf($account);

        Mail::fake();
        $invite = app(PortalCredentialService::class)->issueInvitation($user);

        $this->assertStringStartsWith('https://portal.suempresa.com/#/activar?token=', $invite['link']);
    }

    public function test_reset_link_uses_the_tenant_own_portal_domain(): void
    {
        $account = $this->makeTenant();
        $this->addPortalDomain($account, 'portal.suempresa.com');
        $user = $this->customerOf($account);
        $user->forceFill(['password_hash' => bcrypt('Una-Clave-2026!'), 'email_verified_at' => now()])->save();

        // El "olvidé mi contraseña" llega por el dominio del inquilino: su organización es el contexto.
        app(CurrentOrganization::class)->set((string) $account->tenant_organization_id);

        Mail::fake();
        app(PortalCredentialService::class)->requestPasswordReset($user->email);

        Mail::assertQueued(\App\Modules\Identity\Mail\PortalLinkMail::class, fn ($m): bool => $m->hasTo($user->email)
            && $m->audience === 'portal'
            && str_starts_with($m->url, 'https://portal.suempresa.com/#/restablecer?token='));
    }

    public function test_falls_back_to_the_global_host_without_a_custom_portal_domain(): void
    {
        $account = $this->makeTenant();
        // Dominio pendiente (no activo): no cuenta → host global.
        $this->addPortalDomain($account, 'portal.pendiente.com', 'pending_dns');
        $user = $this->customerOf($account);

        Mail::fake();
        $invite = app(PortalCredentialService::class)->issueInvitation($user);

        $this->assertStringStartsWith('https://panel.nubeconecta.com/portal/#/activar?token=', $invite['link']);
    }

    /**
     * Sin dominio propio verificado pero CON subdominio del inquilino, el enlace usa el
     * portal de SU subdominio (`<sub>.<base_domain>/portal`), no el host global: así el
     * enlace es siempre el de la organización del cliente.
     */
    public function test_invitation_link_uses_the_tenant_subdomain_when_there_is_no_custom_domain(): void
    {
        config(['hub.tenancy.base_domain' => 'nubeconecta.com']);
        $account = $this->makeTenant();
        DB::table('organizations')->where('id', $account->tenant_organization_id)->update(['subdomain' => 'mihosting']);
        $user = $this->customerOf($account);

        Mail::fake();
        $invite = app(PortalCredentialService::class)->issueInvitation($user);

        $this->assertStringStartsWith('https://mihosting.nubeconecta.com/portal/#/activar?token=', $invite['link']);
    }

    public function test_a_tenant_portal_domain_never_leaks_into_another_tenant_link(): void
    {
        $a = $this->makeTenant();
        $this->addPortalDomain($a, 'portal.empresa-a.com');
        $b = $this->makeTenant();
        $this->addPortalDomain($b, 'portal.empresa-b.com');

        Mail::fake();
        $linkA = app(PortalCredentialService::class)->issueInvitation($this->customerOf($a))['link'];
        $linkB = app(PortalCredentialService::class)->issueInvitation($this->customerOf($b))['link'];

        $this->assertStringStartsWith('https://portal.empresa-a.com/#/activar?token=', $linkA);
        $this->assertStringStartsWith('https://portal.empresa-b.com/#/activar?token=', $linkB);
        $this->assertStringNotContainsString('empresa-b.com', $linkA);
        $this->assertStringNotContainsString('empresa-a.com', $linkB);
    }
}
