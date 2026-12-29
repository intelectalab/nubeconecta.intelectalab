<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/** Historia 552: plantillas de catálogo por rubro. Importar crea productos/planes/precios/fichas, idempotente, con permiso y aislamiento por organización. */
final class StarterCatalogTemplateTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->org = (string) $this->admin->organization_id;
        $this->actAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad de Prueba SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/brands', ['code' => 'nubeconecta', 'name' => 'NubeConecta', 'portal_domain' => 'portal.nubeconecta.test', 'default_legal_entity_id' => $entity])->assertCreated();
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    private function countProducts(): int
    {
        return (int) DB::table('products')->where('organization_id', $this->org)->where('code', 'like', 'sc-%')->count();
    }

    public function test_lists_rubros(): void
    {
        $res = $this->getJson('/api/v1/admin/catalog/starter-templates')->assertOk();
        $keys = array_column($res->json('data'), 'key');
        $this->assertEqualsCanonicalizing(['hosting-reventa', 'agencia-web', 'saas-correo'], $keys);
    }

    public function test_import_creates_catalog_scoped_to_organization(): void
    {
        $res = $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import')->assertStatus(201);
        $this->assertSame(8, $res->json('data.created'));
        $this->assertSame(0, $res->json('data.skipped'));

        $this->assertSame(8, $this->countProducts());
        // Todos los productos creados pertenecen a la organización actual (aislamiento).
        $this->assertSame(8, DB::table('products')->where('code', 'like', 'sc-%')->where('organization_id', $this->org)->count());
        $this->assertSame(0, DB::table('products')->where('code', 'like', 'sc-%')->where('organization_id', '<>', $this->org)->count());

        $plans = DB::table('plans')->where('organization_id', $this->org)->where('code', 'like', 'sc-%')->count();
        $this->assertSame(12, $plans);
        $this->assertGreaterThan(0, DB::table('plan_prices')->where('organization_id', $this->org)->where('currency', 'PEN')->count());
        $this->assertSame(8, DB::table('product_listings')->where('organization_id', $this->org)->count());

        // El producto destacado queda marcado como venta en línea.
        $this->assertTrue((bool) DB::table('products')->where('organization_id', $this->org)->where('code', 'sc-host-emprendedor')->value('sellable_online'));
        // Auditoría de la importación.
        $this->assertTrue(DB::table('audit_events')->where('organization_id', $this->org)->where('action', 'catalog_template.imported')->exists());
    }

    public function test_reimport_is_idempotent(): void
    {
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import')->assertStatus(201);
        $before = $this->countProducts();

        $res = $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import')->assertStatus(201);
        $this->assertSame(0, $res->json('data.created'));
        $this->assertSame(8, $res->json('data.skipped'));
        $this->assertSame($before, $this->countProducts()); // sin duplicados
    }

    public function test_unknown_template_is_not_found(): void
    {
        $this->postJson('/api/v1/admin/catalog/starter-templates/no-existe/import')->assertStatus(404);
    }

    public function test_requires_create_permission(): void
    {
        $this->actAs($this->makeUser([])); // sin roles: sin catalog.product.create
        $this->postJson('/api/v1/admin/catalog/starter-templates/hosting-reventa/import')->assertStatus(403);
    }
}
