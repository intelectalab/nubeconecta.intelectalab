<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Services\Contracts\OrgConnectorGateways;

/**
 * Doble de prueba de {@see OrgConnectorGateways}: devuelve los gateways dados sin
 * mirar la organización (null = la org no tiene cuenta → el provisioner cae a manual).
 */
final class FakeOrgGateways implements OrgConnectorGateways
{
    public function __construct(
        private readonly ?WhmGateway $whm = null,
        private readonly ?VpsGateway $vps = null,
        private readonly ?ObjectStorageGateway $objectStorage = null,
    ) {}

    public function whmForOrg(string $organizationId): ?WhmGateway
    {
        return $this->whm;
    }

    public function vpsForOrg(string $organizationId): ?VpsGateway
    {
        return $this->vps;
    }

    public function objectStorageForOrg(string $organizationId): ?ObjectStorageGateway
    {
        return $this->objectStorage;
    }
}
