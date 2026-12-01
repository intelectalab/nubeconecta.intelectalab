<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Listeners;

use App\Modules\Catalog\Events\ProductCatalogChanged;
use App\Modules\WebConnector\Services\CacheInvalidator;
use Illuminate\Support\Facades\DB;

/**
 * Producto o ficha del catálogo cambiados: aviso `catalog` (sin claves) a los
 * sitios activos de las marcas afectadas, para que la página comercial refleje
 * el cambio sin esperar al vencimiento de la caché (M-WCN §9). Con $brandId,
 * solo esa marca (cambio de ficha); sin él, la marca propia del producto más
 * todas las que tengan ficha del producto. Si no hay ninguna todavía (p. ej.
 * un producto recién creado sin ficha ni marca), no hay página que refrescar.
 */
final class InvalidateProductSites
{
    public function __construct(private readonly CacheInvalidator $invalidator) {}

    public function handle(ProductCatalogChanged $event): void
    {
        foreach ($this->brands($event) as $brandId) {
            $this->invalidator->forBrand($event->organizationId, $brandId, 'catalog', [], class_basename($event));
        }
    }

    /** @return list<string> marcas afectadas, sin repetir */
    private function brands(ProductCatalogChanged $event): array
    {
        if ($event->brandId !== null) {
            return [$event->brandId];
        }

        $brands = DB::table('product_listings')
            ->where('organization_id', $event->organizationId)
            ->where('product_id', $event->productId)
            ->whereNull('deleted_at')
            ->distinct()->pluck('brand_id')
            ->map(fn ($id) => (string) $id)->all();

        $own = DB::table('products')->where('id', $event->productId)->value('brand_id');
        if ($own !== null) {
            $brands[] = (string) $own;
        }

        return array_values(array_unique(array_filter($brands)));
    }
}
