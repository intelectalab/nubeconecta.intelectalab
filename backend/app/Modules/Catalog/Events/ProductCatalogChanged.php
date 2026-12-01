<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Producto del catálogo o su ficha por marca creado, editado o borrado. Lo
 * escucha WebConnector para invalidar la caché (alcance `catalog`) de las webs
 * de las marcas afectadas, para que un producto nuevo aparezca en la página sin
 * esperar al vencimiento de la caché. $brandId no nulo = solo esa marca (cambio
 * de ficha); nulo = todas las marcas que publican el producto (cambio del
 * producto). Nombre fuera del contrato de M-CAT §9 (anotado en el README).
 */
final class ProductCatalogChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $productId,
        public readonly ?string $brandId,
        public readonly string $action,
    ) {}
}
