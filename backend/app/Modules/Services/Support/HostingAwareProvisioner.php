<?php

declare(strict_types=1);

namespace App\Modules\Services\Support;

use App\Modules\Catalog\Models\HostingPackageSpec;
use App\Modules\Catalog\Models\VpsPlanSpec;
use App\Modules\Services\Contracts\ServiceProvisioner;
use App\Modules\Services\Models\Service;

/**
 * Enruta cada servicio: VpsProvisioner si el driver de VPS es 'contabo' y el
 * producto tiene ficha VPS con plan de proveedor; WhmProvisioner si el driver de
 * hosting es 'whm' y el servicio es de hosting; en cualquier otro caso,
 * ManualProvisioner.
 *
 * TODO: el campo que marca "hosting" en Product no está confirmado. Se usa la
 * existencia de una ficha HostingPackageSpec con whm_package para el product_id
 * (conservador: sin paquete WHM no hay nada que crear). Sustituir por la
 * categoría/tipo de producto cuando se confirme. Igual para VPS (VpsPlanSpec).
 */
final class HostingAwareProvisioner implements ServiceProvisioner
{
    public function __construct(
        private readonly ManualProvisioner $manual,
        private readonly WhmProvisioner $whm,
        private readonly VpsProvisioner $vps,
    ) {}

    public function provision(Service $service): array
    {
        if ($this->isContaboVps($service)) {
            return $this->vps->provision($service);
        }

        return $this->isWhmHosting($service) ? $this->whm->provision($service) : $this->manual->provision($service);
    }

    private function isContaboVps(Service $service): bool
    {
        if (config('hub.provisioning.vps.driver') !== 'contabo' || $service->product_id === null) {
            return false;
        }

        return VpsPlanSpec::query()->where('product_id', $service->product_id)->whereNotNull('provider_plan_ref')->where('provider_plan_ref', '!=', '')->exists();
    }

    private function isWhmHosting(Service $service): bool
    {
        if (config('hub.provisioning.hosting.driver') !== 'whm' || $service->product_id === null) {
            return false;
        }

        return HostingPackageSpec::query()->where('product_id', $service->product_id)->whereNotNull('whm_package')->where('whm_package', '!=', '')->exists();
    }
}
