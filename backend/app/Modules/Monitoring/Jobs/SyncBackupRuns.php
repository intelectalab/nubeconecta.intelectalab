<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Jobs;

use App\Modules\Monitoring\Services\BackupSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Sincronización automática de respaldos (programada): por cada cuenta de
 * herramienta activa con API habilitada, lee los puntos de restauración reales del
 * nodo y los vuelca en `backup_runs`. Las cuentas sin API quedan en modo manual.
 * Con el driver 'manual' (por defecto) el job no hace nada: es inocuo activarlo.
 */
final class SyncBackupRuns implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3300;

    /** @return array{accounts: int, synced: int, created: int} */
    public function handle(BackupSyncService $sync): array
    {
        return $sync->syncAll();
    }
}
