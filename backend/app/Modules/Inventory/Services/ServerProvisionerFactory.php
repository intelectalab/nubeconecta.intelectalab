<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Connectors\AwsEc2Connector;
use App\Modules\Inventory\Connectors\AwsEc2ServerProvisioner;
use App\Modules\Inventory\Connectors\ContaboServerProvisioner;
use App\Modules\Inventory\Connectors\DigitalOceanConnector;
use App\Modules\Inventory\Connectors\DigitalOceanServerProvisioner;
use App\Modules\Inventory\Connectors\ManualServerProvisioner;
use App\Modules\Inventory\Contracts\ServerProvisioner;
use App\Modules\Inventory\Contracts\VpsGateway;

/**
 * Elige la implementación de `ServerProvisioner` por `providers.connector`. Agregar un
 * proveedor es una entrada nueva aquí (y su clase), sin tocar ventas, facturación ni el portal.
 * Código nulo o desconocido: conector manual (docs/08, alternativa manual).
 *
 * Cada proveedor se construye con las credenciales de la organización ya resueltas
 * (su gateway/conector): el que no se aportó cae a manual, de modo que una org sin
 * cuenta de ese proveedor nunca llama a un proveedor real.
 */
final class ServerProvisionerFactory
{
    public function __construct(
        private readonly VpsGateway $contabo,
        private readonly ?DigitalOceanConnector $digitalOcean = null,
        private readonly ?AwsEc2Connector $aws = null,
    ) {}

    public function make(?string $connector): ServerProvisioner
    {
        return match ($connector === null ? null : strtolower(trim($connector))) {
            'contabo' => new ContaboServerProvisioner($this->contabo),
            'digitalocean' => $this->digitalOcean !== null ? new DigitalOceanServerProvisioner($this->digitalOcean) : new ManualServerProvisioner,
            'aws' => $this->aws !== null ? new AwsEc2ServerProvisioner($this->aws) : new ManualServerProvisioner,
            default => new ManualServerProvisioner,
        };
    }

    public function supports(?string $connector, string $capability): bool
    {
        return in_array($capability, $this->make($connector)->capabilities(), true);
    }
}
