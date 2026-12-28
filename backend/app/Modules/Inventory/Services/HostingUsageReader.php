<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\ServiceUsageReader;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Inventory\Models\ObjectStorageBucket;
use Illuminate\Support\Facades\DB;

/**
 * Consumo del servicio a partir de su(s) cuenta(s) de hosting (espacio usado y
 * contratado, disk_used_mb / disk_quota_mb) y, si el servicio tiene un bucket de
 * almacenamiento de objetos (historia 526), el uso y la cuota de ese bucket. Solo
 * expone cifras de consumo; nunca usuario cPanel, nodo ni proveedor. El ámbito por
 * organización lo aplica el scope global del modelo.
 */
final class HostingUsageReader implements ServiceUsageReader
{
    public function forService(string $serviceId): array
    {
        $metrics = [];

        $accounts = HostingAccount::query()
            ->where('service_id', $serviceId)
            ->whereIn('status', ['active', 'suspended'])
            ->get(['disk_used_mb', 'disk_quota_mb', 'last_synced_at']);
        foreach ($accounts as $account) {
            $at = $account->last_synced_at?->toIso8601String();
            if ($account->disk_used_mb !== null) {
                $metrics[] = ['metric' => 'disk_used', 'value' => (float) $account->disk_used_mb, 'unit' => 'MB', 'measured_at' => $at];
            }
            if ($account->disk_quota_mb !== null) {
                $metrics[] = ['metric' => 'disk_quota', 'value' => (float) $account->disk_quota_mb, 'unit' => 'MB', 'measured_at' => $at];
            }
        }

        foreach ($this->storageMetrics($serviceId) as $metric) {
            $metrics[] = $metric;
        }

        return $metrics;
    }

    /**
     * Uso del bucket de almacenamiento de objetos del servicio (RN-INV-017), si lo
     * tiene. El bucket se empareja por service.custom.storage_bucket = external_id
     * del recurso; en bytes convertidos a MB para reusar el formato del portal.
     *
     * @return list<array{metric: string, value: float, unit: string, measured_at: ?string}>
     */
    private function storageMetrics(string $serviceId): array
    {
        $custom = DB::table('services')->where('id', $serviceId)->value('custom');
        $decoded = json_decode((string) ($custom ?? '{}'), true);
        $bucketName = is_array($decoded) ? trim((string) ($decoded['storage_bucket'] ?? '')) : '';
        if ($bucketName === '') {
            return [];
        }

        $bucket = ObjectStorageBucket::query()
            ->whereHas('resource', fn ($q) => $q->where('external_id', $bucketName))
            ->first(['used_bytes', 'quota_bytes', 'object_count', 'usage_synced_at']);
        if ($bucket === null) {
            return [];
        }

        $at = $bucket->usage_synced_at?->toIso8601String();
        $mb = static fn (int $bytes): float => round($bytes / 1048576, 1);
        $metrics = [['metric' => 'storage_used', 'value' => $mb((int) $bucket->used_bytes), 'unit' => 'MB', 'measured_at' => $at]];
        if ($bucket->quota_bytes !== null) {
            $metrics[] = ['metric' => 'storage_quota', 'value' => $mb((int) $bucket->quota_bytes), 'unit' => 'MB', 'measured_at' => $at];
        }
        $metrics[] = ['metric' => 'object_count', 'value' => (float) $bucket->object_count, 'unit' => 'obj', 'measured_at' => $at];

        return $metrics;
    }
}
