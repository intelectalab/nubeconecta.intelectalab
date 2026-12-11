<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Http\Middleware\AuthenticateSaasService;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantSignup;
use App\Modules\Tenancy\Services\TenantSignupService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M-TEN Fase 1 — pruebas de seguridad de la superficie pública SaaS:
 * token de servicio, token de verificación de correo, aislamiento por
 * organización, y que ni la IP ni la contraseña queden en claro.
 */
final class TenancySecurityTest extends IdentityTestCase
{
    private string $operatorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatorId = (string) Organization::query()->operators()->value('id');
        $this->withHeaders(['Accept' => 'application/json']);
    }

    private function operatorStaff(): User
    {
        app(CurrentOrganization::class)->set($this->operatorId);

        return User::factory()->state(['type' => 'staff', 'organization_id' => $this->operatorId])->create();
    }

    private function serviceToken(): string
    {
        return $this->operatorStaff()->createToken('web-comercial', [AuthenticateSaasService::ABILITY])->plainTextToken;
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

    /** @param array<string,mixed> $extra */
    private function signupPayload(array $extra = []): array
    {
        return array_merge([
            'contact_name' => 'Ana Díaz', 'contact_email' => 'ana@acme.pe', 'contact_phone' => '+51999111222',
            'company_name' => 'Acme Hosting SA', 'customer_count_range' => 'lt_100', 'country' => 'PE',
            'subdomain' => 'acme', 'billing_cycle' => 'monthly',
        ], $extra);
    }

    // --- Token de servicio -------------------------------------------------

    public function test_signups_endpoint_requires_a_service_token(): void
    {
        $this->assertProblem(
            $this->postJson('/api/v1/public/saas/signups', $this->signupPayload()),
            401, 'unauthenticated'
        );
    }

    public function test_service_token_without_the_ability_is_rejected(): void
    {
        $token = $this->operatorStaff()->createToken('web-comercial', ['otra:cosa'])->plainTextToken;

        $this->assertProblem(
            $this->withToken($token)->getJson('/api/v1/public/saas/subdomain-availability?subdomain=acme'),
            401, 'unauthenticated'
        );
    }

    public function test_expired_service_token_is_rejected(): void
    {
        $new = $this->operatorStaff()->createToken('web-comercial', [AuthenticateSaasService::ABILITY]);
        $new->accessToken->forceFill(['expires_at' => now()->subDay()])->save();

        $this->assertProblem(
            $this->withToken($new->plainTextToken)->getJson('/api/v1/public/saas/subdomain-availability?subdomain=acme'),
            401, 'unauthenticated'
        );
    }

    // --- Token de verificación de correo -----------------------------------

    public function test_verification_token_for_a_different_email_is_rejected(): void
    {
        $this->makePublicPlan();
        $token = $this->serviceToken();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 's1'])
            ->postJson('/api/v1/public/saas/signups', $this->signupPayload(['subdomain' => 'acme1']))
            ->assertStatus(202);

        app(CurrentOrganization::class)->set($this->operatorId);
        $signup = TenantSignup::query()->where('subdomain', 'acme1')->firstOrFail();

        // El atacante conoce id y expiración, pero firma con OTRO correo: el MAC no cuadra.
        $expires = now()->addHour()->getTimestamp();
        $payload = $signup->id.'.'.$expires;
        $forged = $payload.'.'.hash_hmac('sha256', $payload.'|'.'otro@atacante.pe', (string) config('app.key'));

        $this->assertProblem(
            $this->postJson('/api/v1/public/saas/signups/verify-email', ['token' => $forged]),
            422, 'validation_failed'
        );
        $this->assertNull($signup->fresh()->email_verified_at);
    }

    public function test_expired_verification_token_is_rejected(): void
    {
        $this->makePublicPlan();
        $token = $this->serviceToken();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 's2'])
            ->postJson('/api/v1/public/saas/signups', $this->signupPayload(['subdomain' => 'acme2']))
            ->assertStatus(202);

        app(CurrentOrganization::class)->set($this->operatorId);
        $signup = TenantSignup::query()->where('subdomain', 'acme2')->firstOrFail();

        $expires = now()->subMinute()->getTimestamp();   // vencido
        $payload = $signup->id.'.'.$expires;
        $expired = $payload.'.'.hash_hmac('sha256', $payload.'|'.strtolower($signup->contact_email), (string) config('app.key'));

        $this->assertProblem(
            $this->postJson('/api/v1/public/saas/signups/verify-email', ['token' => $expired]),
            422, 'validation_failed'
        );
        $this->assertNull($signup->fresh()->email_verified_at);
    }

    // --- Aislamiento por organización --------------------------------------

    public function test_guard_rejects_tenant_account_whose_org_is_not_the_operator(): void
    {
        // Una organización inquilina no puede figurar como organization_id (operadora) de un tenant_account.
        app(CurrentOrganization::class)->set($this->operatorId);
        $tenantOrg = Organization::query()->create([
            'name' => 'Inquilino X', 'slug' => 'inquilino-x-'.Str::random(5), 'kind' => 'tenant', 'country' => 'PE',
        ]);
        $plan = $this->makePublicPlan('iso');

        $this->expectException(QueryException::class);
        DB::table('tenant_accounts')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $tenantOrg->id,            // ← debería ser la operadora
            'tenant_organization_id' => $tenantOrg->id,
            'legal_name' => 'Inquilino X', 'country' => 'PE',
            'contact_name' => 'X', 'contact_email' => 'x@x.pe',
            'subdomain' => 'inquilinox', 'saas_plan_id' => $plan->id,
            'billing_cycle' => 'monthly', 'status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ]);
    }

    // --- Datos sensibles: IP y contraseña ----------------------------------

    public function test_ip_is_stored_hashed_not_in_clear(): void
    {
        $this->makePublicPlan();
        $token = $this->serviceToken();
        $this->withToken($token)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeaders(['Idempotency-Key' => 'ip1'])
            ->postJson('/api/v1/public/saas/signups', $this->signupPayload(['subdomain' => 'acmeip']))
            ->assertStatus(202);

        app(CurrentOrganization::class)->set($this->operatorId);
        $signup = TenantSignup::query()->where('subdomain', 'acmeip')->firstOrFail();

        $this->assertNotNull($signup->ip_hash);
        $this->assertSame(64, strlen((string) $signup->ip_hash));
        $this->assertStringNotContainsString('203.0.113.9', (string) $signup->ip_hash);
    }

    public function test_provisioned_admin_password_is_only_a_hash(): void
    {
        $this->makePublicPlan();
        $token = $this->serviceToken();
        $this->withToken($token)->withHeaders(['Idempotency-Key' => 'pw1'])
            ->postJson('/api/v1/public/saas/signups', $this->signupPayload([
                'subdomain' => 'acmepw', 'contact_email' => 'jefe@acme.pe',
            ]))->assertStatus(202);

        app(CurrentOrganization::class)->set($this->operatorId);
        $signup = TenantSignup::query()->where('subdomain', 'acmepw')->firstOrFail();
        $this->postJson('/api/v1/public/saas/signups/verify-email', ['token' => app(TenantSignupService::class)->makeVerificationToken($signup)])
            ->assertOk()->assertJsonPath('data.status', 'provisioned');

        $tenantOrg = Organization::query()->tenants()->where('slug', '!=', null)
            ->whereKeyNot($this->operatorId)->latest('created_at')->firstOrFail();
        $admin = User::query()->withoutGlobalScope('organization')
            ->where('organization_id', $tenantOrg->id)->where('type', 'staff')->firstOrFail();

        // Hash bcrypt/argon, nunca texto plano; debe exigir cambio al entrar.
        $this->assertMatchesRegularExpression('/^\$(2y|argon2)/', (string) $admin->password_hash);
        $this->assertTrue((bool) $admin->must_change_password);
    }

    // --- Validación del alta ----------------------------------------------

    public function test_reserved_and_invalid_subdomains_are_rejected_on_signup(): void
    {
        $this->makePublicPlan();
        $token = $this->serviceToken();

        $this->assertProblem(
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'r1'])
                ->postJson('/api/v1/public/saas/signups', $this->signupPayload(['subdomain' => 'www'])),
            422, 'validation_failed'
        );
        $this->assertProblem(
            $this->withToken($token)->withHeaders(['Idempotency-Key' => 'r2'])
                ->postJson('/api/v1/public/saas/signups', $this->signupPayload(['subdomain' => 'MAL__format'])),
            422, 'validation_failed'
        );
    }
}
