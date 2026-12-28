<?php

declare(strict_types=1);

namespace Tests\Feature\Customers;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Services\PortalAccessService;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Mail\PortalLinkMail;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\Totp;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Escenarios del modelo por organización (D-53): un mismo correo puede ser cliente
 * de varios inquilinos, con una cuenta de portal INDEPENDIENTE en cada uno. Dentro
 * de UNA organización el correo sigue siendo único. Es el objetivo del cambio:
 * «un cliente puede estar suscrito a otras organizaciones también».
 */
final class CustomerMultiOrgAccessTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const SHARED = 'cliente.multi@correo.test';

    /** Usuario ya existente con el correo compartido en la organización operadora (org A). */
    private User $operatorUser;

    private string $operatorOrgId;

    private Organization $orgB;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        // Org A = operadora (por defecto). Ya hay un cliente con el correo compartido.
        $this->operatorOrgId = app(CurrentOrganization::class)->id();
        $this->operatorUser = User::factory()
            ->state(['organization_id' => $this->operatorOrgId, 'type' => 'customer', 'email' => self::SHARED])
            ->create();

        // Org B = segundo inquilino con sus roles y un administrador de staff.
        $this->orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b', 'country' => 'PE']);
        app(IdentitySeeder::class)->seedRolesFor($this->orgB->id);
        $this->adminB = $this->makeTenantAdmin($this->orgB->id);
    }

    public function test_the_same_email_gets_an_independent_portal_account_in_another_organization(): void
    {
        // En Org B, un contacto con el MISMO correo que ya es cliente de la operadora.
        $brandB = $this->makeBrandInOrgB();
        $contactB = $this->addCustomerContact($brandB, '20100070970', self::SHARED);

        Mail::fake();
        // Contexto de la organización del inquilino, como en una petición de su panel.
        app(CurrentOrganization::class)->set($this->orgB->id);
        // Dar acceso NO se bloquea por el usuario de la otra organización: crea su propia cuenta.
        $granted = app(PortalAccessService::class)->grant($contactB, 'customer_admin');

        $this->assertNotNull($granted->user_id);
        $newUser = User::query()->withoutGlobalScope('organization')->findOrFail($granted->user_id);
        $this->assertSame($this->orgB->id, $newUser->organization_id);
        $this->assertNotSame($this->operatorUser->id, $newUser->id, 'Es una cuenta distinta, no la del operador.');
        Mail::assertQueued(PortalLinkMail::class);

        // Ahora el correo tiene DOS cuentas, una por organización.
        $accounts = User::query()->withoutGlobalScope('organization')
            ->whereRaw('lower(email) = ?', [self::SHARED])->get();
        $this->assertCount(2, $accounts);
        $this->assertEqualsCanonicalizing(
            [$this->operatorOrgId, $this->orgB->id],
            $accounts->pluck('organization_id')->all(),
        );
    }

    public function test_the_same_email_twice_inside_one_organization_is_rejected(): void
    {
        $brandB = $this->makeBrandInOrgB();
        $first = $this->addCustomerContact($brandB, '20100070970', self::SHARED);
        app(CurrentOrganization::class)->set($this->orgB->id);
        app(PortalAccessService::class)->grant($first, 'customer_user');

        // Un segundo contacto (otro cliente) de la MISMA organización con el mismo correo:
        // se bloquea, porque el correo es único DENTRO de la organización.
        $second = $this->addCustomerContact($brandB, '20000000028', self::SHARED);
        app(CurrentOrganization::class)->set($this->orgB->id);
        try {
            app(PortalAccessService::class)->grant($second, 'customer_user');
            $this->fail('Debió rechazar el correo duplicado dentro de la misma organización.');
        } catch (ProblemException $e) {
            $this->assertSame(422, $e->status);
        }
        $this->assertNull(Contact::query()->findOrFail($second->id)->user_id);
    }

    public function test_revoking_in_one_organization_does_not_touch_the_account_in_another(): void
    {
        $brandB = $this->makeBrandInOrgB();
        $contactB = $this->addCustomerContact($brandB, '20100070970', self::SHARED);
        Mail::fake();
        app(CurrentOrganization::class)->set($this->orgB->id);
        app(PortalAccessService::class)->grant($contactB, 'customer_admin');

        // Quitar el acceso en Org B no afecta al usuario del operador (misma dirección de correo).
        app(PortalAccessService::class)->revoke(Contact::query()->findOrFail($contactB->id));

        $this->assertTrue(
            User::query()->withoutGlobalScope('organization')->whereKey($this->operatorUser->id)->exists(),
            'La cuenta del operador sigue intacta.',
        );
        $this->assertSame('active', $this->operatorUser->refresh()->status);
    }

    /** Crea entidad+marca en Org B (vía API como su administrador) y devuelve el id de la marca. */
    private function makeBrandInOrgB(): string
    {
        $this->actingAs($this->adminB);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad B', 'tax_id' => '20000000001'])
            ->assertCreated()->json('data.id');

        return $this->postJson('/api/v1/admin/brands', [
            'code' => 'marca-b-'.bin2hex(random_bytes(3)), 'name' => 'Marca B',
            'portal_domain' => 'b'.bin2hex(random_bytes(3)).'.portal.test', 'default_legal_entity_id' => $entity,
        ])->assertCreated()->json('data.id');
    }

    /** Crea un cliente (con su RUC) y un contacto con el correo dado bajo la marca de Org B. */
    private function addCustomerContact(string $brandId, string $taxId, string $email): Contact
    {
        $this->actingAs($this->adminB);
        $customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente B '.bin2hex(random_bytes(3)), 'tax_id_type' => 'ruc', 'tax_id' => $taxId,
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brandId,
        ])->assertCreated()->json('data.id');
        $contactId = $this->postJson("/api/v1/admin/customers/{$customer}/contacts", [
            'name' => 'Contacto B', 'email' => $email, 'roles' => ['administrative'],
        ])->assertCreated()->json('data.id');

        return Contact::query()->findOrFail($contactId);
    }

    private function makeTenantAdmin(string $organizationId): User
    {
        // MFA inscrito: el gate de permisos exige segundo factor inscrito al staff.
        $user = User::factory()->state([
            'organization_id' => $organizationId, 'type' => 'staff',
            'mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now(),
        ])->create();
        $role = Role::query()->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)->where('code', 'admin')->firstOrFail();
        $user->roles()->attach($role->id, ['organization_id' => $organizationId]);

        return $user->refresh();
    }
}
