<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Http\Middleware\AuthenticateSaasService;
use App\Modules\Tenancy\Mail\TenantSignupVerificationMail;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantSignup;
use App\Modules\Tenancy\Services\TenantSignupService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M-TEN Fase 1 — API pública de la web comercial: planes, verificación de
 * subdominio, registro con verificación de correo y aprovisionamiento automático.
 */
final class TenancySignupTest extends IdentityTestCase
{
    private string $operatorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatorId = (string) Organization::query()->operators()->value('id');
        // La API pública no manda cabeceras de SPA; se prueba como cliente externo.
        $this->withHeaders(['Accept' => 'application/json']);
    }

    private function serviceToken(): string
    {
        app(CurrentOrganization::class)->set($this->operatorId);
        $user = User::factory()->state(['type' => 'staff', 'organization_id' => $this->operatorId])->create();

        return $user->createToken('web-comercial', [AuthenticateSaasService::ABILITY])->plainTextToken;
    }

    private function makePublicPlan(string $code = 'crece'): SaasPlan
    {
        app(CurrentOrganization::class)->set($this->operatorId);

        return SaasPlan::query()->create([
            'code' => $code, 'name' => 'Crece', 'price_minor' => 9900, 'currency' => 'USD',
            'max_customers' => 500, 'max_brands' => 2, 'max_staff_users' => 5,
            'features' => ['wordpress_connector', 'vault'], 'is_public' => true, 'is_featured' => true,
            'sort_order' => 1, 'status' => 'active',
        ]);
    }

    public function test_public_plans_lists_only_public_active_plans(): void
    {
        $this->makePublicPlan('crece');
        app(CurrentOrganization::class)->set($this->operatorId);
        SaasPlan::query()->create(['code' => 'oculto', 'name' => 'Oculto', 'is_public' => false, 'status' => 'active']);
        SaasPlan::query()->create(['code' => 'viejo', 'name' => 'Viejo', 'is_public' => true, 'status' => 'archived']);

        $res = $this->getJson('/api/v1/public/saas/plans')->assertOk();
        $codes = array_column($res->json('data'), 'code');

        $this->assertSame(['crece'], $codes);
        $res->assertJsonPath('data.0.features', ['wordpress_connector', 'vault']);
    }

    public function test_subdomain_availability_requires_service_token(): void
    {
        $this->assertProblem(
            $this->getJson('/api/v1/public/saas/subdomain-availability?subdomain=acme'),
            401, 'unauthenticated'
        );
    }

    public function test_subdomain_availability_reports_states(): void
    {
        $token = $this->serviceToken();

        $this->withToken($token)->getJson('/api/v1/public/saas/subdomain-availability?subdomain=acme')
            ->assertOk()->assertJsonPath('data.available', true);
        $this->withToken($token)->getJson('/api/v1/public/saas/subdomain-availability?subdomain=www')
            ->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.reason', 'reserved');
        $this->withToken($token)->getJson('/api/v1/public/saas/subdomain-availability?subdomain=NO__valido')
            ->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.reason', 'invalid_format');
    }

    public function test_signup_creates_pending_record_sends_email_and_is_idempotent(): void
    {
        Mail::fake();
        $this->makePublicPlan('crece');
        $plan = SaasPlan::query()->withoutGlobalScope('organization')->where('code', 'crece')->first();
        $token = $this->serviceToken();
        $payload = [
            'contact_name' => 'Ana Gómez', 'contact_email' => 'ANA@acme.pe', 'contact_phone' => '+51999111222',
            'company_name' => 'Acme Hosting', 'customer_count_range' => 'from_100_to_500',
            'country' => 'PE', 'subdomain' => 'acme', 'saas_plan_id' => $plan->id, 'billing_cycle' => 'annual',
        ];

        $first = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'k-123'])
            ->postJson('/api/v1/public/saas/signups', $payload)->assertStatus(202);
        $id = $first->json('data.id');
        $first->assertJsonPath('data.status', 'email_pending');

        $this->assertDatabaseHas('tenant_signups', [
            'id' => $id, 'organization_id' => $this->operatorId, 'contact_email' => 'ana@acme.pe',
            'subdomain' => 'acme', 'status' => 'email_pending',
        ]);
        Mail::assertQueued(TenantSignupVerificationMail::class);

        // Mismo Idempotency-Key → mismo registro, no crea otro.
        $again = $this->withToken($token)->withHeaders(['Idempotency-Key' => 'k-123'])
            ->postJson('/api/v1/public/saas/signups', $payload)->assertStatus(202);
        $this->assertSame($id, $again->json('data.id'));
        $this->assertSame(1, TenantSignup::query()->withoutGlobalScope('organization')->where('subdomain', 'acme')->count());
    }

    public function test_duplicate_subdomain_is_marked_duplicate(): void
    {
        Mail::fake();
        $token = $this->serviceToken();
        $base = [
            'contact_name' => 'Uno', 'contact_phone' => '+51999000000',
            'customer_count_range' => 'lt_100', 'subdomain' => 'repetido',
        ];
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'a'])->postJson('/api/v1/public/saas/signups',
            $base + ['contact_email' => 'uno@x.pe', 'company_name' => 'Uno SA'])->assertStatus(202)
            ->assertJsonPath('data.status', 'email_pending');

        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'b'])->postJson('/api/v1/public/saas/signups',
            $base + ['contact_email' => 'dos@x.pe', 'company_name' => 'Dos SA'])->assertStatus(202)
            ->assertJsonPath('data.status', 'duplicate');
    }

    public function test_verify_email_auto_provisions_the_tenant(): void
    {
        Mail::fake();
        $this->makePublicPlan('crece');
        $plan = SaasPlan::query()->withoutGlobalScope('organization')->where('code', 'crece')->first();
        $token = $this->serviceToken();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'k-9'])->postJson('/api/v1/public/saas/signups', [
            'contact_name' => 'Beto', 'contact_email' => 'beto@nube.pe', 'contact_phone' => '+51988000000',
            'company_name' => 'Nube Perú', 'customer_count_range' => 'lt_100', 'subdomain' => 'nubeperu',
            'saas_plan_id' => $plan->id,
        ])->assertStatus(202);

        $signup = TenantSignup::query()->withoutGlobalScope('organization')->where('subdomain', 'nubeperu')->firstOrFail();
        $verifyToken = app(TenantSignupService::class)->makeVerificationToken($signup);

        $this->postJson('/api/v1/public/saas/signups/verify-email', ['token' => $verifyToken])
            ->assertOk()->assertJsonPath('data.status', 'provisioned');

        // La organización inquilina, su cuenta en prueba, su subdominio y el evento del ciclo de vida.
        $tenantOrg = Organization::query()->tenants()->where('subdomain', 'nubeperu')->firstOrFail();
        $this->assertSame('tenant', $tenantOrg->kind);
        $this->assertDatabaseHas('tenant_accounts', [
            'organization_id' => $this->operatorId, 'tenant_organization_id' => $tenantOrg->id,
            'subdomain' => 'nubeperu', 'status' => 'trial', 'saas_plan_id' => $plan->id,
        ]);
        $this->assertDatabaseHas('tenant_domains', [
            'hostname' => 'nubeperu.nubeconecta.com', 'kind' => 'platform_subdomain', 'status' => 'active',
        ]);
        $accountId = DB::table('tenant_accounts')->where('subdomain', 'nubeperu')->value('id');
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $accountId, 'to_status' => 'trial', 'actor_type' => 'system']);
        // El administrador del inquilino existe en su organización.
        $this->assertDatabaseHas('users', ['organization_id' => $tenantOrg->id, 'email' => 'beto@nube.pe', 'type' => 'staff']);
    }

    public function test_verify_email_rejects_a_tampered_token(): void
    {
        Mail::fake();
        $token = $this->serviceToken();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'k-t'])->postJson('/api/v1/public/saas/signups', [
            'contact_name' => 'Cé', 'contact_email' => 'ce@x.pe', 'contact_phone' => '+51977000000',
            'company_name' => 'Ce SA', 'customer_count_range' => 'lt_100', 'subdomain' => 'cesa',
        ])->assertStatus(202);
        $signup = TenantSignup::query()->withoutGlobalScope('organization')->where('subdomain', 'cesa')->firstOrFail();
        $good = app(TenantSignupService::class)->makeVerificationToken($signup);

        $this->assertProblem(
            $this->postJson('/api/v1/public/saas/signups/verify-email', ['token' => $good.'x']),
            422, 'validation_failed'
        );
    }

    public function test_platform_status_and_exchange_rate_are_open(): void
    {
        $this->getJson('/api/v1/public/platform-status')->assertOk()->assertJsonPath('data.status', 'operational');
        $this->getJson('/api/v1/public/exchange-rates/latest')->assertOk()
            ->assertJsonPath('data.base', 'USD')->assertJsonPath('data.quote', 'PEN');
    }
}
