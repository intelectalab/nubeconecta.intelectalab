<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\ServiceUsageReader;
use App\Modules\Inventory\Models\HostingAccount;

/**
 * Consumo del servicio a partir de su(s) cuenta(s) de hosting: espacio usado y
 * contratado (disk_used_mb / disk_quota_mb), con la fecha de la última
 * sincronización. Solo expone cifras de consumo; nunca usuario cPanel, nodo ni
 * proveedor. El ámbito por organización lo aplica el scope global del modelo.
 */
final class HostingUsageReader implements ServiceUsageReader
{
    public function forService(string $serviceId): array
    {
        $accounts = HostingAccount::query()
            ->where('service_id', $serviceId)
            ->whereIn('status', ['active', 'suspended'])
            ->get(['disk_used_mb', 'disk_quota_mb', 'last_synced_at']);

        $metrics = [];
        foreach ($accounts as $account) {
            $at = $account->last_synced_at?->toIso8601String();
            if ($account->disk_used_mb !== null) {
                $metrics[] = ['metric' => 'disk_used', 'value' => (float) $account->disk_used_mb, 'unit' => 'MB', 'measured_at' => $at];
            }
            if ($account->disk_quota_mb !== null) {
                $metrics[] = ['metric' => 'disk_quota', 'value' => (float) $account->disk_quota_mb, 'unit' => 'MB', 'measured_at' => $at];
            }
        }

        return $metrics;
    }
}
