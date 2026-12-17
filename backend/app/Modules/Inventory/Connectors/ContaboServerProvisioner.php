<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerProvisioner;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Data\CreateServer;
use App\Modules\Inventory\Data\ProvisionResult;
use App\Modules\Inventory\Data\ServerState;

/**
 * Contabo como conector `ServerProvisioner` (`providers.connector = contabo`). ENVUELVE la
 * pasarela existente (VpsGateway/ContaboConnector): misma secuencia de llamadas (crear secreto
 * y luego la instancia) y mismos parámetros que hacía VpsProvisioner; no reimplementa HTTP.
 * Contabo no admite clave de idempotencia: la idempotencia la da el llamador (custom.vps_instance_id).
 */
final class ContaboServerProvisioner implements ServerProvisioner
{
    public function __construct(private readonly VpsGateway $gateway) {}

    public function connectorCode(): ?string
    {
        return 'contabo';
    }

    public function capabilities(): array
    {
        // Siempre declara crear: elegir el conector Contabo es la habilitación explícita; sin
        // credenciales la pasarela falla con su mensaje de siempre (comportamiento previo intacto).
        return [self::CAP_CREATE, self::CAP_STATUS];
    }

    public function provisioningModel(): string
    {
        return 'instant';
    }

    public function createServer(CreateServer $cmd, string $idempotencyKey): ProvisionResult
    {
        $secret = $this->gateway->createSecret($cmd->secretName, 'password', $cmd->rootPassword);
        if (! ($secret['ok'] ?? false) || ! isset($secret['secret_id'])) {
            return ProvisionResult::failed('secret', (string) ($secret['error'] ?? 'error desconocido'));
        }
        $secretId = (int) $secret['secret_id'];

        $result = $this->gateway->createInstance([
            'productId' => $cmd->planRef,
            'imageId' => $cmd->imageRef,
            'region' => $cmd->region,
            'period' => $cmd->periodMonths,
            'displayName' => $cmd->hostname,
            'defaultUser' => $cmd->rootUser,
            'rootPassword' => $secretId,
        ]);
        if (! $result['ok'] || trim((string) ($result['external_id'] ?? '')) === '') {
            return ProvisionResult::failed('server', (string) ($result['error'] ?? 'error desconocido'));
        }

        return ProvisionResult::created((string) $result['external_id'], ['contabo_secret_id' => $secretId]);
    }

    public function getServer(string $serverExternalId): ServerState
    {
        $r = $this->gateway->getInstance($serverExternalId);

        return new ServerState((bool) ($r['ok'] ?? false), (string) ($r['status'] ?? 'unknown'), $r['ipv4'] ?? null, $r['error'] ?? null);
    }
}
