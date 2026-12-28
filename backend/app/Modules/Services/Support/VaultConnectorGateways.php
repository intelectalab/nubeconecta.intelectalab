<?php

declare(strict_types=1);

namespace App\Modules\Services\Support;

use App\Modules\Inventory\Connectors\ContaboConnector;
use App\Modules\Inventory\Connectors\S3ObjectStorageConnector;
use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Providers\Contracts\OrgConnectorCredentials;
use App\Modules\Services\Contracts\OrgConnectorGateways;

/**
 * Construye el gateway de hosting (WHM) o VPS (Contabo) con las credenciales de la
 * organización, leídas de la Bóveda a través del contrato de Providers. La
 * configuración NO secreta (URLs, TLS, timeout) sale de config; las credenciales,
 * SIEMPRE de la cuenta de la organización. Si la organización no tiene cuenta con
 * ese conector habilitado, devuelve null (el que llama cae a manual).
 */
final class VaultConnectorGateways implements OrgConnectorGateways
{
    public function __construct(private readonly OrgConnectorCredentials $credentials) {}

    public function whmForOrg(string $organizationId): ?WhmGateway
    {
        $creds = $this->credentials->forOrganization($organizationId, 'whm');
        if ($creds === null) {
            return null;
        }
        $cfg = (array) config('hub.provisioning.hosting.whm', []);

        return new WhmConnector(array_merge(
            ['verify_tls' => $cfg['verify_tls'] ?? true, 'timeout' => $cfg['timeout'] ?? 20],
            $creds,
        ));
    }

    public function vpsForOrg(string $organizationId): ?VpsGateway
    {
        $creds = $this->credentials->forOrganization($organizationId, 'contabo');
        if ($creds === null) {
            return null;
        }
        $cfg = (array) config('hub.provisioning.vps.contabo', []);

        return new ContaboConnector(array_merge([
            'token_url' => $cfg['token_url'] ?? '',
            'api_url' => $cfg['api_url'] ?? '',
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $creds));
    }

    public function objectStorageForOrg(string $organizationId): ?ObjectStorageGateway
    {
        $creds = $this->credentials->forOrganization($organizationId, 's3');
        if ($creds === null) {
            return null;
        }
        $cfg = (array) config('hub.provisioning.storage.s3', []);

        return new S3ObjectStorageConnector(array_merge([
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $creds));
    }
}
