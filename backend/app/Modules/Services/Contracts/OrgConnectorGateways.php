<?php

declare(strict_types=1);

namespace App\Modules\Services\Contracts;

use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Contracts\WhmGateway;

/**
 * Entrega el gateway de hosting/VPS construido con las credenciales de la
 * organización (aprovisionamiento por organización, W1). Devuelve null cuando la
 * organización no tiene una cuenta propia configurada para ese conector: en ese
 * caso el aprovisionamiento cae a MANUAL en vez de usar una credencial global del
 * operador (nunca se aprovisiona en la cuenta de otra organización).
 */
interface OrgConnectorGateways
{
    public function whmForOrg(string $organizationId): ?WhmGateway;

    public function vpsForOrg(string $organizationId): ?VpsGateway;

    public function objectStorageForOrg(string $organizationId): ?ObjectStorageGateway;
}
