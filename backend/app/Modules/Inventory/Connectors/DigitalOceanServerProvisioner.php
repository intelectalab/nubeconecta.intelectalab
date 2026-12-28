<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerProvisioner;
use App\Modules\Inventory\Data\CreateServer;
use App\Modules\Inventory\Data\ProvisionResult;
use App\Modules\Inventory\Data\ServerState;

/**
 * DigitalOcean como conector `ServerProvisioner` (`providers.connector = digitalocean`).
 * ENVUELVE a {@see DigitalOceanConnector}: no reimplementa HTTP. A diferencia de
 * Contabo (que referencia un secreto por id), DigitalOcean no acepta contraseña
 * root en claro al crear; se inyecta por cloud-init (`user_data`). Como Contabo,
 * la API no admite clave de idempotencia: la da el llamador (custom.vps_instance_id).
 */
final class DigitalOceanServerProvisioner implements ServerProvisioner
{
    public function __construct(private readonly DigitalOceanConnector $connector) {}

    public function connectorCode(): ?string
    {
        return 'digitalocean';
    }

    public function capabilities(): array
    {
        // Elegir el conector DigitalOcean es la habilitación explícita; sin token el
        // conector falla con su mensaje de siempre (el llamador cae a manual).
        return [self::CAP_CREATE, self::CAP_STATUS];
    }

    public function provisioningModel(): string
    {
        return 'instant';
    }

    public function createServer(CreateServer $cmd, string $idempotencyKey): ProvisionResult
    {
        $result = $this->connector->createDroplet([
            'name' => $cmd->hostname,
            'region' => $cmd->region,
            'size' => $cmd->planRef,
            'image' => $cmd->imageRef,
            'user_data' => $this->cloudInit($cmd->rootUser, $cmd->rootPassword),
        ]);
        if (! ($result['ok'] ?? false) || trim((string) ($result['external_id'] ?? '')) === '') {
            return ProvisionResult::failed('server', (string) ($result['error'] ?? 'error desconocido'));
        }

        return ProvisionResult::created((string) $result['external_id']);
    }

    public function getServer(string $serverExternalId): ServerState
    {
        $r = $this->connector->getDroplet($serverExternalId);

        return new ServerState(
            (bool) ($r['ok'] ?? false),
            $this->normalizeStatus((string) ($r['status'] ?? '')),
            $r['ipv4'] ?? null,
            $r['error'] ?? null,
        );
    }

    /** cloud-init que fija la clave root y habilita el acceso por contraseña. La clave nunca se registra. */
    private function cloudInit(string $user, string $password): string
    {
        return "#cloud-config\nchpasswd:\n  expire: false\n  list: |\n    {$user}:{$password}\nssh_pwauth: true\n";
    }

    /** Estado crudo de DigitalOcean → enum normalizado de ServerState. */
    private function normalizeStatus(string $status): string
    {
        return match (strtolower($status)) {
            'new' => 'pending',
            'active' => 'running',
            'off' => 'stopped',
            'archive' => 'deleted',
            default => 'unknown',
        };
    }
}
