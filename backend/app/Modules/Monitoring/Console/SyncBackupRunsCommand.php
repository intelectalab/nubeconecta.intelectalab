<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Console;

use App\Modules\Monitoring\Services\BackupSyncService;
use Illuminate\Console\Command;

/** Ejecuta a mano la sincronización de respaldos de todas las cuentas con API. */
final class SyncBackupRunsCommand extends Command
{
    protected $signature = 'backups:sync';

    protected $description = 'Lee por API los respaldos reales del nodo y los vuelca en backup_runs';

    public function handle(BackupSyncService $sync): int
    {
        $r = $sync->syncAll();
        $this->info("Cuentas: {$r['accounts']} · puntos vistos: {$r['synced']} · corridas nuevas: {$r['created']}");

        return self::SUCCESS;
    }
}
