<?php

declare(strict_types=1);

namespace App\Modules\Automation\Contracts;

use App\Modules\Automation\Models\ExternalMigration;

/**
 * Lee un sistema de origen (volcado, API o paquete CSV) para una migración.
 * Cada origen (WHMCS, Blesta, WHM, API a medida, CSV…) implementa este contrato;
 * el resto del módulo no conoce el formato del origen (frontera por Contracts/).
 */
interface ExternalSourceReader
{
    /** ¿Este lector atiende el origen de esta migración? */
    public function supports(ExternalMigration $migration): bool;

    /**
     * Analiza el origen sin escribir en destino: conteos por entidad y mapeo propuesto.
     *
     * @return array{counts: array<string,int>, mapping: array<string,mixed>}
     */
    public function analyze(ExternalMigration $migration): array;

    /**
     * Recorre los registros de una entidad del origen, normalizados.
     * Cada elemento: external_id (id en el origen), data (campos normalizados)
     * y sha256 (huella del registro de origen, para idempotencia).
     *
     * @return iterable<array{external_id: string, data: array<string,mixed>, sha256: string}>
     */
    public function records(ExternalMigration $migration, string $entity): iterable;
}
