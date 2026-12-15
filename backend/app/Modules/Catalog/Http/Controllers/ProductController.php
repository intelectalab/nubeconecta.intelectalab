<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Brands\Models\Brand;
use App\Modules\Catalog\Events\ProductCatalogChanged;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductListing;
use App\Shared\Http\Controllers\ResourceController;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * /api/v1/admin/products (catalog.product.*), P-CAT-01/02. El detalle trae
 * planes con sus precios y las fichas por marca. Un producto usado en pedidos
 * o servicios no se borra: se desactiva (M-CAT §5).
 */
final class ProductController extends ResourceController
{
    protected function model(): string
    {
        return Product::class;
    }

    protected function entity(): string
    {
        return 'product';
    }

    protected function with(): array
    {
        return ['category:id,code,name,kind', 'plans.prices', 'listings', 'hostingSpec:id,product_id,whm_package'];
    }

    protected function rules(Request $request, ?Model $model): array
    {
        $org = app(CurrentOrganization::class)->id();
        $req = $model === null ? 'required' : 'sometimes';

        return [
            'code' => [$model === null ? 'nullable' : 'sometimes', 'string', 'max:80', 'regex:/^[A-Za-z0-9]+([._-][A-Za-z0-9]+)*$/'],
            'category_id' => [$req, 'uuid', Rule::exists('product_categories', 'id')->where('organization_id', $org)],
            'brand_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'name' => [$req, 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'billing_type' => [$req, Rule::in(['recurring', 'one_time'])],
            'provisioning_rule' => ['sometimes', Rule::in(['manual', 'automatic'])],
            'requires_contract' => ['sometimes', 'boolean'],
            'export_eligible' => ['sometimes', 'boolean'],
            'tax_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
            'sellable_online' => ['sometimes', 'boolean'],
            'custom' => ['sometimes', 'array'],
        ];
    }

    protected function sortable(): array
    {
        return ['code', 'name', 'created_at', 'updated_at'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function filters(): array
    {
        return ['category_id' => 'category_id', 'brand_id' => 'brand_id', 'is_active' => 'is_active', 'sellable_online' => 'sellable_online', 'billing_type' => 'billing_type'];
    }

    protected function query(): Builder
    {
        $query = parent::query();
        $q = trim((string) request()->query('q', ''));
        if ($q !== '') {
            $query->where(fn (Builder $w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('code', 'ilike', "%{$q}%"));
        }
        $brand = request()->attributes->get('catalog.brand');
        if (is_string($brand)) {
            $query->where(fn (Builder $w) => $w->whereNull('brand_id')->orWhere('brand_id', $brand));
        }

        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        // filter[brand_id] incluye los productos de todas las marcas (brand_id NULL).
        $brand = $request->input('filter.brand_id');
        if (is_string($brand) && $brand !== '') {
            $filter = (array) $request->input('filter', []);
            unset($filter['brand_id']);
            $request->merge(['filter' => $filter]);
            $request->attributes->set('catalog.brand', $brand);
        }

        return parent::index($request);
    }

    /** Conteos para la franja de resumen del listado (org-scopeado por el modelo). */
    public function summary(): JsonResponse
    {
        $row = Product::query()->selectRaw(
            'count(*) as total,'
            .' count(*) filter (where is_active) as active,'
            .' count(*) filter (where not is_active) as inactive,'
            .' count(*) filter (where sellable_online) as sellable'
        )->first();

        return response()->json(['data' => [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'inactive' => (int) $row->inactive,
            'sellable' => (int) $row->sellable,
        ]]);
    }

    /** Si el operador no escribe código, se genera uno corto y secuencial (PRD-000001). */
    protected function beforeSave(Model $model, array $data, bool $creating): void
    {
        if ($creating && (string) ($model->code ?? '') === '') {
            $org = app(CurrentOrganization::class)->id();
            DB::table('code_sequences')->insertOrIgnore(['organization_id' => $org, 'entity' => 'product', 'prefix' => 'PRD', 'padding' => 6, 'next_value' => 1]);
            $model->code = DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'product'])->code;
        }
    }

    protected function beforeDelete(Model $model): void
    {
        if (DB::table('order_items')->where('product_id', $model->getKey())->exists() || DB::table('services')->where('product_id', $model->getKey())->exists()) {
            throw new ProblemException(409, 'product_in_use', 'El producto tiene pedidos o servicios: desactívelo en lugar de borrarlo.');
        }
    }

    protected function afterSave(Model $model, bool $creating, ?array $before): void
    {
        $this->syncOnlineListings($model);
        ProductCatalogChanged::dispatch($model->organization_id, $model->getKey(), null, $creating ? 'created' : 'updated');
    }

    /**
     * Un producto marcado «venta en línea» obtiene su ficha por marca (product_listings)
     * para que aparezca en la web comercial, sin crearla a mano. Idempotente: crea la que
     * falte, restaura la que estuviera archivada y nunca borra ni pisa una ficha ya curada.
     * Producto de una marca → esa marca; «todas las marcas» → todas las marcas.
     */
    private function syncOnlineListings(Model $product): void
    {
        if (! (bool) $product->getAttribute('sellable_online')) {
            return;
        }
        $brand = $product->getAttribute('brand_id');
        $brandIds = $brand !== null
            ? [(string) $brand]
            : Brand::query()->pluck('id')->map(static fn ($id) => (string) $id)->all();

        foreach ($brandIds as $brandId) {
            $listing = ProductListing::withTrashed()
                ->where('product_id', $product->getKey())
                ->where('brand_id', $brandId)
                ->first();
            if ($listing === null) {
                ProductListing::create([
                    'product_id' => $product->getKey(),
                    'brand_id' => $brandId,
                    'display_name' => ['es' => (string) $product->getAttribute('name')],
                    'sellable_online' => true,
                ]);
            } elseif ($listing->trashed()) {
                $listing->restore();
                $listing->update(['sellable_online' => true]);
            }
        }
    }

    protected function afterDelete(Model $model): void
    {
        ProductCatalogChanged::dispatch($model->organization_id, $model->getKey(), null, 'deleted');
    }
}
