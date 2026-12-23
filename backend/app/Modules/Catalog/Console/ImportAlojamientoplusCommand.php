<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console;

use App\Shared\Organization\CurrentOrganization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importa el catálogo público de AlojamientoPlus (categorías, productos, planes, precios y
 * listings) a la organización y marca del inquilino, desde un JSON normalizado
 * ({@see database/data/alojamientoplus-catalog.json}, derivado de los datos del sitio).
 *
 * - Idempotente: upsert por `code` (categoría/producto/plan) y por (plan,moneda,vigencia).
 *   Re-ejecutar actualiza; no borra lo que no está en el archivo.
 * - Sin valores de negocio en código: nombres, precios y características vienen del archivo;
 *   el IGV (moneda y tasa) se lee de `tax_rates` de la organización.
 * - Precios: el archivo trae el precio del sitio (bruto, IGV incluido). El Hub guarda el
 *   NETO (`price_minor = round(bruto × 100 / (1 + tasa))`), igual que el resto del catálogo;
 *   el endpoint público vuelve a aplicar el IGV al mostrar (RN-CAT / WpPublicController).
 * - `product_categories` no tiene columna de descripción: el subtítulo/"incluye" del grupo
 *   no se persiste (el endpoint de planes tampoco lo expone).
 *
 * Gotcha de prod: ejecutar como DB_OWNER (no el usuario de runtime), ver notas de despliegue.
 */
final class ImportAlojamientoplusCommand extends Command
{
    protected $signature = 'catalog:import-alojamientoplus
        {--file= : Ruta al JSON normalizado (por defecto database/data/alojamientoplus-catalog.json)}
        {--org= : Id de la organización destino (por defecto la organización operadora resuelta)}
        {--brand= : Código o id de la marca destino (obligatorio)}
        {--block= : Importar solo este bloque del archivo (ej. hosting); por defecto todos}
        {--dry-run : No escribe; informa qué crearía/actualizaría}';

    protected $description = 'Importa el catálogo de AlojamientoPlus (por bloques) a una marca, desde un JSON normalizado';

    private string $org;

    private string $brand;

    private float $taxFactor = 1.0;

    private string $effectiveFrom = '2026-01-01';

    private bool $pricesIncludeTax = true;

    private bool $dryRun = false;

    /** @var array<string,int> */
    private array $created = ['categories' => 0, 'products' => 0, 'plans' => 0, 'prices' => 0, 'listings' => 0];

    /** @var array<string,int> */
    private array $updated = ['categories' => 0, 'products' => 0, 'plans' => 0, 'prices' => 0, 'listings' => 0];

    public function handle(CurrentOrganization $organization): int
    {
        $this->dryRun = (bool) $this->option('dry-run');

        $path = (string) ($this->option('file') ?: database_path('data/alojamientoplus-catalog.json'));
        if (! is_file($path)) {
            $this->error("No existe el archivo: {$path}");

            return self::FAILURE;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ! isset($data['blocks']) || ! is_array($data['blocks'])) {
            $this->error('JSON inválido: falta la clave "blocks".');

            return self::FAILURE;
        }

        $org = (string) ($this->option('org') ?: $organization->idOrNull());
        if ($org === '') {
            $this->error('No se pudo resolver la organización. Pasa --org.');

            return self::FAILURE;
        }
        $organization->set($org);
        $this->org = $org;

        $brand = $this->resolveBrand((string) $this->option('brand'));
        if ($brand === null) {
            $this->error('Marca no encontrada en la organización. Pasa --brand=<código|id> de una marca existente.');

            return self::FAILURE;
        }
        $this->brand = $brand;

        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];
        $this->pricesIncludeTax = (bool) ($meta['prices_include_tax'] ?? true);
        $this->effectiveFrom = (string) ($meta['effective_from'] ?? $this->effectiveFrom);
        $taxCode = (string) ($meta['tax_code'] ?? 'igv');
        if (! $this->resolveTaxFactor($taxCode)) {
            $this->error("No hay tasa de impuesto '{$taxCode}' vigente en la organización (tabla tax_rates). Siémbrala antes de importar.");

            return self::FAILURE;
        }

        $only = $this->option('block') ? (string) $this->option('block') : null;

        $run = function () use ($data, $only): void {
            foreach ($data['blocks'] as $block => $content) {
                if ($only !== null && $block !== $only) {
                    continue;
                }
                $content = (array) $content;
                $parents = $this->resolveParents((array) ($content['parents'] ?? []));
                foreach ((array) ($content['categories'] ?? []) as $category) {
                    $this->importCategory((array) $category, $parents);
                }
            }
        };

        if ($this->dryRun) {
            // Transacción con rollback: detecta existentes y cuenta sin dejar rastro.
            DB::beginTransaction();
            try {
                $run();
            } finally {
                DB::rollBack();
            }
        } else {
            DB::transaction($run);
        }

        $this->report();

        return self::SUCCESS;
    }

    /**
     * Resuelve (reutiliza o crea) la categoría top-level por kind bajo la que cuelgan los
     * grupos. El esquema solo admite una top-level por kind no-custom
     * (índice product_categories_kind_uq), así que los grupos van como hijos (parent_id).
     *
     * @param  array<int,mixed>  $parents
     * @return array<string,string>  kind => id de la categoría padre
     */
    private function resolveParents(array $parents): array
    {
        $map = [];
        foreach ($parents as $parent) {
            $parent = (array) $parent;
            $kind = (string) $parent['kind'];
            $existing = DB::table('product_categories')->where('organization_id', $this->org)
                ->where('kind', $kind)->whereNull('parent_id')->value('id');
            if ($existing !== null) {
                $map[$kind] = (string) $existing;

                continue;
            }
            $id = (string) Str::uuid();
            DB::table('product_categories')->insert([
                'id' => $id, 'organization_id' => $this->org, 'code' => (string) $parent['code'],
                'name' => (string) $parent['name'], 'kind' => $kind, 'shortcode_type' => null,
                'parent_id' => null, 'sort_order' => 0,
            ]);
            $this->created['categories']++;
            $map[$kind] = $id;
        }

        return $map;
    }

    /**
     * @param  array<string,mixed>  $category
     * @param  array<string,string>  $parents  kind => id de la categoría padre
     */
    private function importCategory(array $category, array $parents): void
    {
        $code = (string) $category['code'];
        $parentKind = isset($category['parent_kind']) ? (string) $category['parent_kind'] : null;
        $parentId = $parentKind !== null ? ($parents[$parentKind] ?? null) : null;
        $categoryId = $this->upsert('product_categories', ['code' => $code], [
            'name' => (string) $category['name'],
            'kind' => (string) $category['kind'],
            'shortcode_type' => $category['shortcode_type'] ?? null,
            'sort_order' => (int) ($category['sort_order'] ?? 0),
            'parent_id' => $parentId,
        ], 'categories');

        foreach ((array) ($category['products'] ?? []) as $product) {
            $this->importProduct($categoryId, (array) $product);
        }
    }

    /** @param array<string,mixed> $product */
    private function importProduct(string $categoryId, array $product): void
    {
        $code = (string) $product['code'];
        $productId = $this->upsert('products', ['code' => $code], [
            'category_id' => $categoryId,
            'brand_id' => $this->brand,
            'name' => (string) $product['name'],
            'billing_type' => (string) ($product['billing_type'] ?? 'recurring'),
            'tax_code' => 'igv',
            'is_active' => true,
            'sellable_online' => (bool) ($product['sellable_online'] ?? false),
            'deleted_at' => null,
            'custom' => json_encode(['source' => 'alojamientoplus-web']),
        ], 'products');

        foreach ((array) ($product['prices'] ?? []) as $price) {
            $this->importPlan($productId, $code, (array) $price);
        }

        $this->upsert('product_listings', ['product_id' => $productId, 'brand_id' => $this->brand, 'deleted_at' => null], [
            'display_name' => json_encode(['es' => (string) ($product['display_name'] ?? $product['name'])]),
            'tagline' => json_encode((object) []),
            'highlights' => json_encode(array_values((array) ($product['highlights'] ?? []))),
            'sellable_online' => (bool) ($product['sellable_online'] ?? false),
            'is_featured' => (bool) ($product['is_featured'] ?? false),
            'sort_order' => (int) ($product['sort_order'] ?? 0),
        ], 'listings');
    }

    /** @param array<string,mixed> $price */
    private function importPlan(string $productId, string $productCode, array $price): void
    {
        $cycle = (string) $price['cycle'];
        $currency = (string) ($price['currency'] ?? 'PEN');
        $planCode = "{$productCode}-{$cycle}";
        $planId = $this->upsert('plans', ['code' => $planCode], [
            'product_id' => $productId,
            'name' => "{$productCode} {$cycle}",
            'cycle' => $cycle,
            'is_active' => true,
            'deleted_at' => null,
            'limits' => json_encode((object) []),
        ], 'plans');

        $gross = (float) $price['amount_gross'];
        $netMinor = $this->pricesIncludeTax
            ? (int) round($gross * 100 / $this->taxFactor)
            : (int) round($gross * 100);

        $this->upsert('plan_prices', ['plan_id' => $planId, 'currency' => $currency, 'effective_from' => $this->effectiveFrom], [
            'price_minor' => $netMinor,
            'setup_fee_minor' => 0,
        ], 'prices');
    }

    /**
     * Upsert idempotente scoped a la organización. Devuelve el id (real, o uno provisional en
     * dry-run si no existía). Lleva la cuenta de creados/actualizados por tipo.
     *
     * @param  array<string,mixed>  $keys
     * @param  array<string,mixed>  $values
     */
    private function upsert(string $table, array $keys, array $values, string $counter): string
    {
        $where = ['organization_id' => $this->org] + $keys;
        $query = DB::table($table);
        foreach ($where as $column => $value) {
            $value === null ? $query->whereNull($column) : $query->where($column, $value);
        }
        $id = $query->value('id');

        if ($id !== null) {
            $this->updated[$counter]++;
            DB::table($table)->where('id', $id)->update($values + ['updated_at' => now()]);

            return (string) $id;
        }

        $this->created[$counter]++;
        $id = (string) Str::uuid();
        DB::table($table)->insert(['id' => $id] + $where + $values);

        return $id;
    }

    private function resolveBrand(string $brand): ?string
    {
        if ($brand === '') {
            return null;
        }
        $id = DB::table('brands')->where('organization_id', $this->org)->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('code', $brand)->orWhereRaw('id::text = ?', [$brand]))
            ->value('id');

        return $id === null ? null : (string) $id;
    }

    private function resolveTaxFactor(string $code): bool
    {
        $today = now()->toDateString();
        $rate = DB::table('tax_rates')->where('organization_id', $this->org)->where('code', $code)
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->value('rate_percent');
        if ($rate === null) {
            return false;
        }
        $this->taxFactor = 1.0 + ((float) $rate) / 100.0;

        return true;
    }

    private function report(): void
    {
        $prefix = $this->dryRun ? '[dry-run] ' : '';
        foreach ($this->created as $type => $n) {
            $this->line("{$prefix}{$type}: creados {$n}, actualizados {$this->updated[$type]}");
        }
        $this->info("{$prefix}Importación de AlojamientoPlus completa en la marca {$this->option('brand')}.");
    }
}
