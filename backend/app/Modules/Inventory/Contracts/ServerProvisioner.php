<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

use App\Modules\Inventory\Data\CreateServer;
use App\Modules\Inventory\Data\ProvisionResult;
use App\Modules\Inventory\Data\ServerState;

/**
 * Venta de VPS y dedicados con cualquier proveedor (docs/08, `ServerProvisioner`; docs/00 §29;
 * historia 522). FASE 1: solo el subconjunto de venta (capacidades, crear, consultar). La parte
 * `ServerConnector` (inventario, snapshots, reinicio) y listPlans/listImages/listRegions,
 * powerOff/powerOn/destroy y findByIdempotencyKey llegan en la fase 2.
 *
 * Igual que VpsGateway, las operaciones NUNCA lanzan por fallos de red o de la API: devuelven
 * `ok=false`. Crear un servidor es una COMPRA REAL: en desarrollo y pruebas, solo conectores simulados.
 */
interface ServerProvisioner
{
    public const CAP_CREATE = 'server.instances.create';

    public const CAP_STATUS = 'server.instances.status';

    /** Código de `providers.connector` que implementa esta clase (null: modo manual). */
    public function connectorCode(): ?string;

    /**
     * Qué admite ESTA cuenta. El caso de uso consulta esto antes de llamar; sin la capacidad
     * degrada a la alternativa manual (docs/08, reglas comunes).
     *
     * @return list<string>
     */
    public function capabilities(): array;

    /** instant | order | template (docs/08). */
    public function provisioningModel(): string;

    /** COMPRA REAL. La clave de idempotencia identifica el servidor en el proveedor cuando este lo admite. */
    public function createServer(CreateServer $cmd, string $idempotencyKey): ProvisionResult;

    public function getServer(string $serverExternalId): ServerState;
}
