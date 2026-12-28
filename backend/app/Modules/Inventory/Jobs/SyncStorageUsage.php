<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Jobs;

use App\Modules\Inventory\Services\StorageUsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Medición programada del uso del almacenamiento de objetos (historia 526,
 * RN-INV-017): por cada cuenta de almacenamiento activa con API, lee el uso real
 * de cada bucket y abre/resuelve la alerta de cuota. Inocuo mientras ninguna
 * organización tenga una cuenta de almacenamiento configurada.
 */
final class SyncStorageUsage implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3300;

    /** @return array{accounts: int, buckets: int, raised: int, resolved: int} */
    public function handle(StorageUsageService $service): array
    {
        return $service->syncAll();
    }
}
