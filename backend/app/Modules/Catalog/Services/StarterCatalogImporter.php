<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Events\ProductCatalogChanged;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Plantillas de catálogo por rubro (historia 552): el inquilino elige un rubro y
 * carga a SU catálogo un conjunto de productos de arranque con precios de referencia,
 * editables después. Idempotente por (organization_id, code): lo que ya existe no se
 * toca (no pisa lo que el inquilino editó), solo se crea lo que falta. Los datos viven
 * en database/seeds/catalog_templates.json, no en el código.
 */
final class StarterCatalogImporter
{
    /** @var array<string, mixed>|null */
    private static ?array $data = null;

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, mixed> */
    private function data(): array
    {
        if (self::$data === null) {
            $path = base_path('database/seeds/catalog_templates.json');
            self::$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        }

        return self::$data;
    }

    /** Rubros disponibles para mostrar en la UI (sin crear nada). @return list<array<string, mixed>> */
    public function available(): array
    {
        return array_map(static fn (array $t): array => [
            'key' => $t['key'],
            'name' => $t['name'],
            'description' => $t['description'],
            'categories' => count($t['categories']),
            'products' => count($t['products']),
        ], $this->data()['templates']);
    }

    /** @return array<string, mixed>|null */
    private function find(string $key): ?array
    {
        foreach ($this->data()['templates'] as $t) {
            if ($t['key'] === $key) {
                return $t;
            }
        }

        return null;
    }

    /**
     * Importa el rubro al catálogo de la organización actual. $brandId debe ser una marca
     * de la organización (el controlador lo valida); si es null, toma la primera marca.
     *
     * @return array{template: string, created: int, skipped: int, brand_id: string}
     */
    public function import(string $key, ?string $brandId = null): array
    {
        $template = $this->find($key);
        if ($template === null) {
            throw ProblemException::notFound();
        }
        $org = $this->organization->id();
        $brand = $brandId ?? DB::table('brands')->where('organization_id', $org)->whereNull('deleted_at')->orderBy('created_at')->value('id');
        if ($brand === null) {
            throw ProblemException::badRequest('Registra una marca antes de cargar un catálogo de arranque.');
        }
        $from = (string) ($this->data()['effective_from'] ?? '2026-01-01');

        $result = DB::transaction(function () use ($template, $org, $brand, $from): array {
            $created = 0;
            $skipped = 0;
            $sort = (int) DB::table('product_listings')->where('organization_id', $org)->where('brand_id', $brand)->max('sort_order');

            $categoryIds = [];
            foreach ($template['categories'] as $cat) {
                $categoryIds[$cat['code']] = $this->category($org, $cat);
            }

            foreach ($template['products'] as $p) {
                $existing = DB::table('products')->where('organization_id', $org)->where('code', $p['code'])->value('id');
                if ($existing !== null) {
                    $skipped++;

                    continue; // No tocar lo que ya existe (respeta ediciones del inquilino).
                }
                $productId = (string) Str::uuid();
                DB::table('products')->insert([
                    'id' => $productId, 'organization_id' => $org, 'code' => $p['code'],
                    'category_id' => $categoryIds[$p['category']], 'brand_id' => $brand, 'name' => $p['name'],
                    'description' => $p['tagline'] ?? null, 'billing_type' => $p['billing_type'],
                    'requires_contract' => false, 'is_active' => true, 'sellable_online' => (bool) $p['online'],
                    'custom' => json_encode(new \stdClass, JSON_THROW_ON_ERROR),
                ]);
                $created++;

                foreach ($p['plans'] as $plan) {
                    $planId = (string) Str::uuid();
                    DB::table('plans')->insert([
                        'id' => $planId, 'organization_id' => $org, 'product_id' => $productId,
                        'code' => $p['code'].'-'.$plan['cycle'], 'name' => $plan['name'], 'cycle' => $plan['cycle'],
                        'is_active' => true, 'limits' => json_encode((object) ($plan['limits'] ?? []), JSON_THROW_ON_ERROR),
                    ]);
                    foreach (($plan['prices'] ?? []) as $currency => $amount) {
                        DB::table('plan_prices')->insert([
                            'id' => (string) Str::uuid(), 'organization_id' => $org, 'plan_id' => $planId,
                            'currency' => $currency, 'price_minor' => (int) round(((float) $amount) * 100),
                            'setup_fee_minor' => 0, 'effective_from' => $from,
                        ]);
                    }
                }

                DB::table('product_listings')->insert([
                    'id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $productId, 'brand_id' => $brand,
                    'display_name' => json_encode(['es' => $p['name']], JSON_THROW_ON_ERROR),
                    'tagline' => json_encode(['es' => $p['tagline'] ?? ''], JSON_THROW_ON_ERROR),
                    'sellable_online' => (bool) $p['online'], 'is_featured' => (bool) ($p['featured'] ?? false),
                    'sort_order' => ++$sort,
                ]);
            }

            return ['created' => $created, 'skipped' => $skipped];
        });

        $this->audit->record('catalog_template.imported', 'product', null, null, null, [
            'template' => $key, 'brand_id' => $brand, 'created' => $result['created'], 'skipped' => $result['skipped'],
        ]);
        // Invalida la caché del catálogo de esa marca para que aparezca en la web.
        ProductCatalogChanged::dispatch($org, '', $brand, 'imported');

        return ['template' => $key, 'created' => $result['created'], 'skipped' => $result['skipped'], 'brand_id' => $brand];
    }

    /**
     * Categoría por (organización, código); la crea si falta.
     *
     * @param  array<string, mixed>  $cat
     */
    private function category(string $org, array $cat): string
    {
        $id = DB::table('product_categories')->where('organization_id', $org)->where('code', $cat['code'])->value('id');
        if ($id !== null) {
            return (string) $id;
        }
        $id = (string) Str::uuid();
        DB::table('product_categories')->insert([
            'id' => $id, 'organization_id' => $org, 'code' => $cat['code'], 'name' => $cat['name'],
            'kind' => $cat['kind'], 'shortcode_type' => $cat['shortcode_type'] ?? null, 'sort_order' => 0,
        ]);

        return $id;
    }
}
