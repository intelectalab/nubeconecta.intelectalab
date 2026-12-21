<?php

declare(strict_types=1);

namespace App\Modules\Automation\Contracts;

use App\Modules\Automation\Models\ExternalMigration;

/**
 * Crea en el destino un registro de una entidad migrada. Cada módulo de destino
 * (Customers, Services, Domains, Billing…) proveerá su implementación por su
 * carpeta Contracts/, respetando su validación, estados y auditoría; el módulo
 * de migración nunca escribe en las tablas de otro módulo directamente.
 *
 * Mientras un módulo no ofrezca su destino, la implementación por etapas
 * (StagedMigrationTarget) deja el registro en la bitácora como `skipped` con el
 * motivo, de forma reanudable: al añadir el destino real, se reanuda la migración.
 */
interface MigrationTarget
{
    /**
     * @param  array<string,mixed>  $data  registro normalizado del origen
     * @return array{status:string, target_table?:?string, target_id?:?string, message?:?string}
     *         status: imported | skipped | error
     */
    public function import(ExternalMigration $migration, string $entity, array $data): array;
}
