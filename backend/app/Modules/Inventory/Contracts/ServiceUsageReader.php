<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/**
 * Lee el consumo público de un servicio (último valor leído por API): lo que el
 * portal muestra como "consumo" en el detalle del servicio (M-PRT §125). Inventory
 * lo implementa sobre sus cuentas de hosting; otros módulos (Services) lo consumen
 * solo por este contrato, sin importar los modelos de Inventory.
 */
interface ServiceUsageReader
{
    /**
     * Métricas de consumo del servicio, cada una con la forma de PortalMetric del
     * contrato (metric, value, unit, measured_at). Vacío si no hay datos.
     *
     * @return list<array{metric: string, value: float, unit: string, measured_at: ?string}>
     */
    public function forService(string $serviceId): array;
}
