<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Comando catalog:import-alojamientoplus: siembra el catálogo del inquilino desde un JSON
 * normalizado. Verifica mapeo, neto por IGV, idempotencia, dry-run y aislamiento por marca.
 */
final class ImportAlojamientoplusTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private string $brand;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'AlojamientoPlus SAC', 'tax_id' => '20000000002'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'alojamientoplus', 'name' => 'AlojamientoPlus', 'portal_domain' => 'portal.alojamientoplus.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->org = (string) DB::table('brands')->where('id', $this->brand)->value('organization_id');
        // IGV 18 % vigente para la organización (el importador lo exige para calcular el neto).
        if (! DB::table('tax_rates')->where('organization_id', $this->org)->where('code', 'igv')->exists()) {
            DB::table('tax_rates')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'organization_id' => $this->org, 'code' => 'igv',
                'name' => 'IGV', 'country' => 'PE', 'rate_percent' => '18.0000', 'effective_from' => '2011-03-01',
            ]);
        }
    }

    private function fixture(): string
    {
        $data = [
            'meta' => ['prices_include_tax' => true, 'tax_code' => 'igv', 'currency' => 'PEN', 'effective_from' => '2026-01-01'],
            'blocks' => ['hosting' => [
                'parents' => [
                    ['code' => 'hosting', 'name' => 'Hosting compartido', 'kind' => 'shared_hosting'],
                    ['code' => 'reseller', 'name' => 'Reseller', 'kind' => 'reseller_hosting'],
                ],
                'categories' => [
                    [
                        'code' => 'test-hosting-web', 'slug' => 'test-hosting-web', 'name' => 'Hosting web',
                        'kind' => 'shared_hosting', 'parent_kind' => 'shared_hosting', 'shortcode_type' => 'test-hosting-web', 'sort_order' => 10,
                        'products' => [
                            ['code' => 'test-hosting-web-1gb', 'name' => 'Plan 1GB', 'display_name' => 'Plan 1GB', 'billing_type' => 'recurring', 'is_featured' => false, 'sellable_online' => false, 'sort_order' => 1, 'highlights' => ['1 GB de espacio', 'SSL instalado'], 'limits' => [], 'prices' => [['cycle' => 'annual', 'currency' => 'PEN', 'amount_gross' => 105]]],
                            ['code' => 'test-hosting-web-5gb', 'name' => 'Plan 5GB', 'display_name' => 'Plan 5GB', 'billing_type' => 'recurring', 'is_featured' => true, 'sellable_online' => false, 'sort_order' => 2, 'highlights' => ['5 GB de espacio'], 'limits' => [], 'prices' => [['cycle' => 'annual', 'currency' => 'PEN', 'amount_gross' => 165]]],
                        ],
                    ],
                    [
                        // Segunda categoría shared_hosting: prueba la exención del índice kind_uq (va como hijo).
                        'code' => 'test-hosting-web-mayor', 'slug' => 'test-hosting-web-mayor', 'name' => 'Planes con mayor espacio',
                        'kind' => 'shared_hosting', 'parent_kind' => 'shared_hosting', 'shortcode_type' => 'test-hosting-web-mayor', 'sort_order' => 20,
                        'products' => [
                            ['code' => 'test-hosting-web-50gb', 'name' => 'Plan 50GB', 'display_name' => 'Plan 50GB', 'billing_type' => 'recurring', 'is_featured' => false, 'sellable_online' => false, 'sort_order' => 3, 'highlights' => ['50 GB de espacio'], 'limits' => [], 'prices' => [['cycle' => 'annual', 'currency' => 'PEN', 'amount_gross' => 510]]],
                        ],
                    ],
                    [
                        'code' => 'test-hosting-reseller', 'slug' => 'test-hosting-reseller', 'name' => 'Reseller',
                        'kind' => 'reseller_hosting', 'parent_kind' => 'reseller_hosting', 'shortcode_type' => 'test-hosting-reseller', 'sort_order' => 30,
                        'products' => [
                            ['code' => 'test-reseller-1', 'name' => 'Reseller 1', 'display_name' => 'Reseller 1', 'billing_type' => 'recurring', 'is_featured' => false, 'sellable_online' => false, 'sort_order' => 4, 'highlights' => ['25 cuentas'], 'limits' => [], 'prices' => [['cycle' => 'monthly', 'currency' => 'PEN', 'amount_gross' => 125], ['cycle' => 'annual', 'currency' => 'PEN', 'amount_gross' => 1400]]],
                        ],
                    ],
                ],
            ]],
        ];
        $path = tempnam(sys_get_temp_dir(), 'apcat').'.json';
        file_put_contents($path, json_encode($data));

        return $path;
    }

    private function import(string $file, bool $dryRun = false): int
    {
        return Artisan::call('catalog:import-alojamientoplus', array_filter([
            '--file' => $file, '--org' => $this->org, '--brand' => 'alojamientoplus', '--block' => 'hosting', '--dry-run' => $dryRun,
        ]));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $file = $this->fixture();
        $this->assertSame(0, $this->import($file, dryRun: true));
        $this->assertDatabaseMissing('products', ['organization_id' => $this->org, 'code' => 'test-hosting-web-1gb']);
        $this->assertDatabaseMissing('product_categories', ['organization_id' => $this->org, 'code' => 'test-hosting-web']);
        @unlink($file);
    }

    public function test_imports_catalog_with_net_prices_and_is_idempotent(): void
    {
        $file = $this->fixture();
        $this->assertSame(0, $this->import($file));

        // Estructura creada.
        $this->assertDatabaseHas('product_categories', ['organization_id' => $this->org, 'code' => 'test-hosting-web', 'kind' => 'shared_hosting', 'shortcode_type' => 'test-hosting-web']);
        $this->assertDatabaseHas('product_categories', ['organization_id' => $this->org, 'code' => 'test-hosting-reseller', 'kind' => 'reseller_hosting']);
        $this->assertSame(4, DB::table('products')->where('organization_id', $this->org)->whereIn('code', ['test-hosting-web-1gb', 'test-hosting-web-5gb', 'test-hosting-web-50gb', 'test-reseller-1'])->count());
        $this->assertSame(5, DB::table('plans')->where('organization_id', $this->org)->whereIn('code', ['test-hosting-web-1gb-annual', 'test-hosting-web-5gb-annual', 'test-hosting-web-50gb-annual', 'test-reseller-1-monthly', 'test-reseller-1-annual'])->count());

        // Padre/hijo: una sola categoría shared_hosting top-level (el padre); los dos grupos
        // shared_hosting cuelgan de él (parent_id) — esto es lo que el índice kind_uq exigía.
        $parent = DB::table('product_categories')->where('organization_id', $this->org)->where('kind', 'shared_hosting')->whereNull('parent_id')->get();
        $this->assertCount(1, $parent);
        $parentId = (string) $parent->first()->id;
        foreach (['test-hosting-web', 'test-hosting-web-mayor'] as $childCode) {
            $this->assertSame($parentId, (string) DB::table('product_categories')->where('organization_id', $this->org)->where('code', $childCode)->value('parent_id'));
        }

        // Precio guardado NETO: round(105 × 100 / 1.18) = 8898 (bruto al público ≈ 10500 = S/105).
        $plan1 = DB::table('plans')->where('organization_id', $this->org)->where('code', 'test-hosting-web-1gb-annual')->value('id');
        $this->assertSame(8898, (int) DB::table('plan_prices')->where('plan_id', $plan1)->where('currency', 'PEN')->value('price_minor'));
        $planR = DB::table('plans')->where('organization_id', $this->org)->where('code', 'test-reseller-1-annual')->value('id');
        $this->assertSame((int) round(1400 * 100 / 1.18), (int) DB::table('plan_prices')->where('plan_id', $planR)->value('price_minor'));

        // Listing: destacado + highlights planos + marca correcta.
        $prod5 = DB::table('products')->where('organization_id', $this->org)->where('code', 'test-hosting-web-5gb')->value('id');
        $listing = DB::table('product_listings')->where('product_id', $prod5)->first();
        $this->assertSame($this->brand, (string) $listing->brand_id);
        $this->assertTrue((bool) $listing->is_featured);
        $this->assertSame(['5 GB de espacio'], json_decode((string) $listing->highlights, true));
        $this->assertSame(['es' => 'Plan 5GB'], json_decode((string) $listing->display_name, true));

        // Idempotencia: segunda corrida no duplica (ni padres ni hijos).
        $this->assertSame(0, $this->import($file));
        $this->assertSame(4, DB::table('products')->where('organization_id', $this->org)->whereIn('code', ['test-hosting-web-1gb', 'test-hosting-web-5gb', 'test-hosting-web-50gb', 'test-reseller-1'])->count());
        $this->assertCount(1, DB::table('product_categories')->where('organization_id', $this->org)->where('kind', 'shared_hosting')->whereNull('parent_id')->get());
        $this->assertSame(1, DB::table('product_listings')->where('product_id', $prod5)->count());
        $this->assertSame(1, DB::table('plan_prices')->where('plan_id', $plan1)->count());
        @unlink($file);
    }

    public function test_fails_without_tax_rate(): void
    {
        DB::table('tax_rates')->where('organization_id', $this->org)->where('code', 'igv')->delete();
        $file = $this->fixture();
        $this->assertSame(1, $this->import($file));
        $this->assertDatabaseMissing('products', ['organization_id' => $this->org, 'code' => 'test-hosting-web-1gb']);
        @unlink($file);
    }

    public function test_fails_with_unknown_brand(): void
    {
        $file = $this->fixture();
        $code = Artisan::call('catalog:import-alojamientoplus', ['--file' => $file, '--org' => $this->org, '--brand' => 'no-existe', '--block' => 'hosting']);
        $this->assertSame(1, $code);
        $this->assertDatabaseMissing('product_categories', ['organization_id' => $this->org, 'code' => 'test-hosting-web']);
        @unlink($file);
    }
}
