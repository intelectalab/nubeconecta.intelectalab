<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\LoginService;
use App\Modules\Identity\Services\Totp;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Login y correo por organización (D-53). Con dos inquilinos:
 * - el login busca el correo DENTRO de la organización del host (cada cuenta entra
 *   por el link de SU organización; el host del operador cae en la operadora);
 * - cada petición autenticada queda aislada a la organización de su usuario;
 * - el mismo correo puede tener una cuenta en varias organizaciones (único por org,
 *   no global).
 */
final class MultiTenantAuthTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $userA;

    private User $userB;

    private Organization $orgB;

    protected function setUp(): void
    {
        parent::setUp();

        // Org A = la organización por defecto (ya sembrada por IdentitySeeder).
        $this->userA = $this->makeUser(['admin'], self::PASSWORD, mfa: true);

        // Org B = segundo inquilino con sus propios roles de sistema.
        $this->orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b', 'country' => 'PE']);
        app(IdentitySeeder::class)->seedRolesFor($this->orgB->id);
        $this->userB = $this->makeTenantUser($this->orgB->id, 'admin');

        // Que la organización operadora de la petición la fije el middleware, no el setup.
        app(CurrentOrganization::class)->set(null);
        $this->app->forgetScopedInstances();
    }

    public function test_login_is_scoped_to_the_organization_of_the_host(): void
    {
        $login = app(LoginService::class);

        // En el contexto de Org B (el host de su inquilino) entra el usuario de Org B.
        app(CurrentOrganization::class)->set($this->orgB->id);
        $this->assertSame($this->userB->id, $login->attempt(strtoupper($this->userB->email), self::PASSWORD)->id);

        // En el contexto de Org A (operadora por defecto) entra el usuario de Org A.
        app(CurrentOrganization::class)->set((string) $this->userA->organization_id);
        $this->assertSame($this->userA->id, $login->attempt($this->userA->email, self::PASSWORD)->id);
    }

    public function test_login_from_another_orgs_host_does_not_reach_the_account(): void
    {
        // Desde el contexto de Org A, el correo del usuario de Org B no se encuentra:
        // la cuenta solo entra por el host de SU organización (sin cruces).
        app(CurrentOrganization::class)->set((string) $this->userA->organization_id);
        $this->expectException(ValidationException::class);
        app(LoginService::class)->attempt($this->userB->email, self::PASSWORD);
    }

    public function test_an_authenticated_session_is_isolated_to_its_tenant(): void
    {
        // Tras autenticar en Org B, la sesión solo ve a los usuarios de su inquilino.
        $this->actingAs($this->userB);
        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonFragment(['email' => $this->userB->email])
            ->assertJsonMissing(['email' => $this->userA->email]);
    }

    public function test_requests_of_tenant_b_user_only_see_tenant_b(): void
    {
        $this->actingAs($this->userB);
        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonFragment(['email' => $this->userB->email])
            ->assertJsonMissing(['email' => $this->userA->email]);
    }

    public function test_requests_of_tenant_a_user_only_see_tenant_a(): void
    {
        $this->actingAs($this->userA);
        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonFragment(['email' => $this->userA->email])
            ->assertJsonMissing(['email' => $this->userB->email]);
    }

    public function test_route_model_binding_does_not_cross_tenants(): void
    {
        $this->actingAs($this->userA);
        // El usuario de Org B no existe para un operador de Org A: 404, no 403.
        $this->getJson('/api/v1/admin/users/'.$this->userB->id)->assertNotFound();
    }

    public function test_the_same_email_can_have_an_account_in_several_organizations(): void
    {
        // El mismo correo que el usuario de Org A puede ser cuenta en Org B (único por
        // organización, no global): un cliente puede estar suscrito a varios inquilinos.
        User::factory()
            ->state(['organization_id' => $this->orgB->id, 'type' => 'customer', 'email' => $this->userA->email])
            ->create();

        $this->assertSame(2, User::query()->withoutGlobalScope('organization')
            ->whereRaw('lower(email) = ?', [mb_strtolower($this->userA->email)])->count());
    }

    public function test_the_same_email_twice_in_one_organization_is_rejected(): void
    {
        // Dentro de la MISMA organización el correo sigue siendo único (users_org_email_uq).
        $this->expectException(QueryException::class);

        User::factory()
            ->state(['organization_id' => (string) $this->userA->organization_id, 'type' => 'staff', 'email' => $this->userA->email])
            ->create();
    }

    private function makeTenantUser(string $organizationId, string $roleCode): User
    {
        $user = User::factory()
            ->state(['organization_id' => $organizationId, 'type' => 'staff'])
            ->withPassword(self::PASSWORD)
            ->state(['mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])
            ->create();

        $role = Role::query()->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)->where('code', $roleCode)->firstOrFail();
        $user->roles()->attach($role->id, ['organization_id' => $organizationId]);

        return $user->refresh();
    }
}
