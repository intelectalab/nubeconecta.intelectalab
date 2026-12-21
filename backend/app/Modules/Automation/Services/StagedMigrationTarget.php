<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use App\Modules\Automation\Contracts\MigrationTarget;
use App\Modules\Automation\Models\ExternalMigration;

/**
 * Destino por etapas: deja cada registro en la bitácora como `skipped` con el
 * motivo, sin escribir en otros módulos. La creación real de clientes, servicios,
 * dominios y facturas (historial) se activa cuando cada módulo provea su
 * implementación de MigrationTarget (tramo siguiente). Es reanudable: al añadir
 * el destino real, se vuelve a ejecutar la migración y los `skipped` se importan.
 */
final class StagedMigrationTarget implements MigrationTarget
{
    public function import(ExternalMigration $migration, string $entity, array $data): array
    {
        return [
            'status' => 'skipped',
            'message' => "La creación de «{$entity}» en el destino está pendiente del contrato de importación de su módulo.",
        ];
    }
}
