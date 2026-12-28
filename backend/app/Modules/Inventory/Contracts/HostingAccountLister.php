<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/**
 * Conector de hosting capaz de listar las cuentas que ve (solo lectura), para la
 * sincronización de inventario (historia 547). La capacidad `list_accounts` en
 * capabilities() indica que soporta el listado; si falta, la sincronización crea
 * una tarea asistida en vez de llamar al conector.
 */
interface HostingAccountLister
{
    /** @return list<string> */
    public function capabilities(): array;

    /**
     * Lista las cuentas del proveedor.
     *
     * @return array{ok: bool, accounts?: list<array<string, mixed>>, error?: string}
     */
    public function listAccountsResult(): array;
}
