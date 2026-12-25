<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Customers\Models\Customer;
use App\Modules\Domains\Models\Domain;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Models\Organization;
use App\Modules\Orders\Models\Order;
use App\Modules\Providers\Models\Provider;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Quote;
use App\Modules\Services\Models\Service;
use App\Modules\Support\Models\Ticket;
use App\Modules\Vault\Models\Secret;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Aislamiento por organización (CLAUDE.md regla 2). Demuestra que:
 *  - TODO modelo de negocio inyecta el filtro `organization_id = <org actual>` en
 *    su consulta base (el scope global de BelongsToOrganization), para cualquiera
 *    de los 12 módulos que guardan datos de clientes; y
 *  - a nivel de datos, un usuario de la Org A no ve, cuenta ni resuelve por id los
 *    registros de la Org B (y viceversa).
 *
 * Es la red de aislamiento a nivel de aplicación (el scope global). La seguridad de
 * filas de PostgreSQL (T-45) sería la segunda capa; esta prueba cubre la primera, que
 * es la que hoy separa a los inquilinos.
 */
final class OrganizationIsolationTest extends IdentityTestCase
{
    /** Un modelo por cada módulo que guarda datos de clientes. */
    private const BUSINESS_MODELS = [
        Customer::class, Ticket::class, Invoice::class, Payment::class,
        Domain::class, Service::class, Contract::class, Quote::class,
        Lead::class, Secret::class, Order::class, Provider::class,
    ];

    public function test_every_business_model_filters_by_the_current_organization(): void
    {
        $org = (string) Organization::query()->value('id');
        app(CurrentOrganization::class)->set($org);

        foreach (self::BUSINESS_MODELS as $class) {
            /** @var Model $model */
            $model = new $class;
            $query = $model->newQuery();
            $sql = $query->toSql();

            // Filtro de igualdad por organization_id (identificadores citados por el driver).
            $this->assertMatchesRegularExpression(
                '/"organization_id"\s*=\s*\?/',
                $sql,
                "El modelo {$class} no filtra por organization_id: una consulta base podría cruzar organizaciones.",
            );
            $this->assertContains(
                $org,
                $query->getBindings(),
                "El modelo {$class} no ata la organización actual en el filtro.",
            );
        }
    }

    public function test_the_scope_bound_value_follows_the_current_organization(): void
    {
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b-iso', 'country' => 'PE']);

        app(CurrentOrganization::class)->set($orgB->id);
        $this->assertContains($orgB->id, Customer::query()->getBindings());

        $orgA = (string) Organization::query()->where('id', '!=', $orgB->id)->value('id');
        app(CurrentOrganization::class)->set($orgA);
        $this->assertContains($orgA, Customer::query()->getBindings());
        $this->assertNotContains($orgB->id, Customer::query()->getBindings());
    }

    public function test_users_of_one_organization_are_invisible_to_another_at_the_data_layer(): void
    {
        // Org A por defecto (sembrada). Org B, segundo inquilino con sus roles.
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b-iso2', 'country' => 'PE']);
        app(IdentitySeeder::class)->seedRolesFor($orgB->id);

        $userB = User::factory()->state(['organization_id' => $orgB->id, 'type' => 'staff'])->create();
        $orgA = (string) Organization::query()->where('id', '!=', $orgB->id)->value('id');
        $userA = User::factory()->state(['organization_id' => $orgA, 'type' => 'staff'])->create();

        // Contexto = Org A: solo ve a su usuario; el de Org B no existe para él.
        app(CurrentOrganization::class)->set($orgA);
        $this->assertTrue(User::query()->whereKey($userA->id)->exists());
        $this->assertNull(User::query()->find($userB->id));
        $this->assertSame(0, User::query()->where('organization_id', $orgB->id)->count());

        // Contexto = Org B: la vista se invierte.
        app(CurrentOrganization::class)->set($orgB->id);
        $this->assertTrue(User::query()->whereKey($userB->id)->exists());
        $this->assertNull(User::query()->find($userA->id));
    }

    /** Cadena mínima entidad legal → marca → cliente para una organización dada (como hub_owner). */
    private function seedCustomer(string $orgId, string $suffix): string
    {
        $legalEntityId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $legalEntityId, 'organization_id' => $orgId,
            'legal_name' => "Emisora {$suffix}", 'tax_id' => '20'.random_int(100000000, 999999999),
        ]);
        $brandId = (string) Str::uuid();
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $orgId,
            'code' => 'brand-'.strtolower($suffix).'-'.Str::lower(Str::random(6)), 'name' => "Marca {$suffix}",
            'default_legal_entity_id' => $legalEntityId,
        ]);
        $customerId = (string) Str::uuid();
        DB::table('customers')->insert([
            'id' => $customerId, 'organization_id' => $orgId,
            'code' => 'CUS-'.$suffix.'-'.Str::upper(Str::random(5)), 'type' => 'company',
            'legal_name' => "Cliente {$suffix}", 'normalized_name' => "cliente {$suffix}",
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brandId,
        ]);

        return $customerId;
    }

    public function test_platform_queries_can_opt_out_but_only_explicitly(): void
    {
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b-iso3', 'country' => 'PE']);
        app(IdentitySeeder::class)->seedRolesFor($orgB->id);
        $userB = User::factory()->state(['organization_id' => $orgB->id, 'type' => 'staff'])->create();

        $orgA = (string) Organization::query()->where('id', '!=', $orgB->id)->value('id');
        app(CurrentOrganization::class)->set($orgA);

        // Con el scope: invisible. Sin el scope (solo plataforma): visible.
        $this->assertNull(User::query()->find($userB->id));
        $this->assertNotNull(User::query()->withoutGlobalScope('organization')->find($userB->id));
    }
}
