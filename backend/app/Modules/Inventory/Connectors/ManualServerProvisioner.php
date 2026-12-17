<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerProvisioner;
use App\Modules\Inventory\Data\CreateServer;
use App\Modules\Inventory\Data\ProvisionResult;
use App\Modules\Inventory\Data\ServerState;

/**
 * Alternativa manual / simulada (`providers.connector` nulo o sin conector construido): sin
 * capacidades, no llama a ningún proveedor. Es la que usan desarrollo y pruebas.
 */
final class ManualServerProvisioner implements ServerProvisioner
{
    public function connectorCode(): ?string
    {
        return null;
    }

    public function capabilities(): array
    {
        return [];
    }

    public function provisioningModel(): string
    {
        return 'instant';
    }

    public function createServer(CreateServer $cmd, string $idempotencyKey): ProvisionResult
    {
        return ProvisionResult::failed('server', 'Sin conector de servidores: el personal debe crear el servidor a mano.');
    }

    public function getServer(string $serverExternalId): ServerState
    {
        return new ServerState(false, 'unknown', null, 'Sin conector de servidores.');
    }
}
