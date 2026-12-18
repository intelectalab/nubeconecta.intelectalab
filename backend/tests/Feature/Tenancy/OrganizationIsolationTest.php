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
use App\Shared\Organization\Platform;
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

    /**
     * Segunda capa (T-45, RLS piloto sobre `customers`): corriendo como el rol de runtime
     * `hub_app` (SIN bypassrls), PostgreSQL no devuelve filas de otra organización NI SIQUIERA
     * cuando la consulta se salta el scope de aplicación. El escape explícito `Platform::crossOrg`
     * (GUC app.rls_bypass) es el único camino para cruzar organizaciones.
     */
    public function test_rls_blocks_cross_org_on_customers_even_without_the_app_scope(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('RLS es solo PostgreSQL.');
        }
        // Necesita el rol de runtime hub_app (sin bypassrls) para ejercer RLS; en entornos
        // sin ese rol (p. ej. el Postgres de CI) la prueba se omite en vez de fallar.
        if (DB::selectOne("SELECT 1 AS ok FROM pg_roles WHERE rolname = 'hub_app'") === null) {
            $this->markTestSkipped('Requiere el rol hub_app (sin bypassrls).');
        }

        $orgA = (string) Organization::query()->value('id');
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'inquilino-b-rls', 'country' => 'PE'])->id;
        $custA = $this->seedCustomer($orgA, 'A');
        $custB = $this->seedCustomer($orgB, 'B');

        app(CurrentOrganization::class)->set($orgA);
        DB::statement('SET ROLE hub_app'); // baja a un rol sin bypassrls: RLS aplica
        try {
            // Aun saltándose el scope global, la base solo devuelve el cliente de la Org A.
            $this->assertNotNull(Customer::query()->withoutGlobalScope('organization')->find($custA));
            $this->assertNull(Customer::query()->withoutGlobalScope('organization')->find($custB), 'RLS debe ocultar el cliente de otra organización en la base.');
            $this->assertSame(1, Customer::query()->withoutGlobalScope('organization')->count());

            // El escape explícito (crossOrg → app.rls_bypass) es el único que cruza organizaciones.
            $both = Platform::crossOrg(fn () => Customer::query()->withoutGlobalScope('organization')->count());
            $this->assertSame(2, $both);

            // Y al salir del crossOrg vuelve a quedar aislada.
            $this->assertSame(1, Customer::query()->withoutGlobalScope('organization')->count());
        } finally {
            DB::statement('RESET ROLE');
        }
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
