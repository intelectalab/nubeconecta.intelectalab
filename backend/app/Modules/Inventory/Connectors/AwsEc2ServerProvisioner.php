<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerProvisioner;
use App\Modules\Inventory\Data\CreateServer;
use App\Modules\Inventory\Data\ProvisionResult;
use App\Modules\Inventory\Data\ServerState;

/**
 * AWS EC2 como conector `ServerProvisioner` (`providers.connector = aws`).
 * ENVUELVE a {@see AwsEc2Connector}: no reimplementa HTTP ni la firma. La región
 * la fija el conector (endpoint regional), así que `CreateServer->region` no se
 * usa aquí. La clave root se inyecta por cloud-init (`user_data`), como DigitalOcean.
 * La API no admite clave de idempotencia: la da el llamador (custom.vps_instance_id).
 */
final class AwsEc2ServerProvisioner implements ServerProvisioner
{
    public function __construct(private readonly AwsEc2Connector $connector) {}

    public function connectorCode(): ?string
    {
        return 'aws';
    }

    public function capabilities(): array
    {
        return [self::CAP_CREATE, self::CAP_STATUS];
    }

    public function provisioningModel(): string
    {
        return 'instant';
    }

    public function createServer(CreateServer $cmd, string $idempotencyKey): ProvisionResult
    {
        $result = $this->connector->runInstance([
            'image' => $cmd->imageRef,
            'type' => $cmd->planRef,
            'name' => $cmd->hostname,
            'user_data' => $this->cloudInit($cmd->rootUser, $cmd->rootPassword),
        ]);
        if (! ($result['ok'] ?? false) || trim((string) ($result['external_id'] ?? '')) === '') {
            return ProvisionResult::failed('server', (string) ($result['error'] ?? 'error desconocido'));
        }

        return ProvisionResult::created((string) $result['external_id']);
    }

    public function getServer(string $serverExternalId): ServerState
    {
        $r = $this->connector->describeInstance($serverExternalId);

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

    /** Estado crudo de EC2 → enum normalizado de ServerState. */
    private function normalizeStatus(string $status): string
    {
        return match (strtolower($status)) {
            'pending' => 'pending',
            'running' => 'running',
            'stopping', 'stopped' => 'stopped',
            'shutting-down', 'terminated' => 'deleted',
            default => 'unknown',
        };
    }
}
