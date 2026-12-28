<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/**
 * Conector de servidores/cloud capaz de listar las instancias que ve (solo
 * lectura), para la sincronización de inventario (historia 547). La capacidad
 * `list_instances` en capabilities() indica que soporta el listado; si falta, la
 * sincronización crea una tarea asistida en vez de llamar al conector.
 */
interface ServerLister
{
    /** @return list<string> */
    public function capabilities(): array;

    /**
     * Lista las instancias del proveedor.
     *
     * @return array{ok: bool, instances?: list<array<string, mixed>>, error?: string}
     */
    public function listInstances(): array;
}
