<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

/**
 * Consulta de DNS público para verificar dominios propios del inquilino (M-TEN).
 * Abstraído para poder sustituirlo en pruebas por un doble determinista.
 */
interface DnsResolver
{
    /**
     * Valores de los registros TXT del host (sin comillas), o lista vacía.
     *
     * @return list<string>
     */
    public function txtRecords(string $host): array;

    /** Destino del registro CNAME del host (sin punto final), o null si no hay. */
    public function cnameTarget(string $host): ?string;
}
