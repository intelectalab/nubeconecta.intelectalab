<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Mail\PanelInvitationMail;
use App\Modules\Identity\Mail\PortalLinkMail;
use App\Modules\Identity\Services\PortalCredentialService;
use App\Modules\Identity\Services\UserTokenService;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Services\TenantSignupService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Alta SaaS self-service: el administrador del inquilino recibe una invitación al PANEL
 * (no al portal) para crear su contraseña, y puede aceptarla aunque sea staff.
 */
final class TenantAdminInvitationTest extends IdentityTestCase
{
    private function provisionSelfService(): User
    {
        $operatorOrgId = (string) DB::table('organizations')->where('kind', 'operator')->value('id');
        app(CurrentOrganization::class)->set($operatorOrgId);
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $operatorOrgId, 'key' => 'tenancy.signup.auto_approve', 'scope_type' => 'global', 'scope_id' => null],
            ['id' => (string) Str::uuid(), 'value' => json_encode(true), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]
        );
        SaasPlan::query()->create([
            'organization_id' => $operatorOrgId, 'code' => 'pro', 'name' => 'Pro', 'price_minor' => 9900,
            'currency' => 'PEN', 'is_public' => true, 'status' => 'active', 'max_staff_users' => 10,
            'max_customers' => 500, 'max_services' => 1000,
        ]);

        $svc = app(TenantSignupService::class);
        $signup = $svc->register([
            'company_name' => 'Agencia Inv', 'contact_name' => 'Rosa Vega', 'contact_email' => 'rosa@agenciainv.test',
            'contact_phone' => '999888777', 'country' => 'PE', 'customer_count_range' => 'lt_100',
            'subdomain' => 'agenciainv', 'saas_plan_id' => null, 'billing_cycle' => 'monthly', 'source' => 'website',
        ], (string) Str::uuid());
        $svc->verifyEmail($svc->makeVerificationToken($signup->refresh()));

        return User::query()->withoutGlobalScope('organization')
            ->where('email', 'rosa@agenciainv.test')->firstOrFail();
    }

    public function test_self_service_admin_gets_a_panel_invitation_not_a_portal_one(): void
    {
        Mail::fake();
        $admin = $this->provisionSelfService();

        $this->assertSame('staff', $admin->type);
        Mail::assertQueued(PanelInvitationMail::class, fn (PanelInvitationMail $m) => $m->hasTo('rosa@agenciainv.test'));
        Mail::assertNotQueued(PortalLinkMail::class);
        // El enlace apunta al panel (#activar), no al portal.
        $this->assertStringContainsString('#activar?token=', PanelInvitationMail::link('abc'));
    }

    public function test_a_staff_admin_can_accept_the_invitation_and_set_a_password(): void
    {
        Mail::fake();
        $admin = $this->provisionSelfService();

        $token = app(UserTokenService::class)->issue($admin, UserTokenService::INVITATION);
        app(PortalCredentialService::class)->acceptInvitation($token, 'Clave-Nueva-2026!');

        $admin->refresh();
        $this->assertFalse((bool) $admin->must_change_password);
        $this->assertTrue(Hash::check('Clave-Nueva-2026!', (string) $admin->password_hash));
    }
}
