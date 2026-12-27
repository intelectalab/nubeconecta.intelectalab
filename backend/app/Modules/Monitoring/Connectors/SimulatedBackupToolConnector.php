<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Connectors;

use App\Modules\Monitoring\Contracts\BackupToolGateway;
use Illuminate\Support\Carbon;

/**
 * Conector de respaldos SIMULADO (sandbox) para desarrollo y pruebas: devuelve
 * puntos de restauración diarios deterministas derivados del objetivo, sin tocar
 * ningún servidor real. Nunca se usa en producción salvo que se elija a propósito
 * con HUB_BACKUP_DRIVER=simulated. Imita el contrato real (nunca lanza).
 */
final class SimulatedBackupToolConnector implements BackupToolGateway
{
    public function __construct(private readonly int $points = 7) {}

    public function capabilities(): array
    {
        return ['list', 'trigger'];
    }

    public function listBackups(string $target): array
    {
        $seed = crc32($target);
        $today = Carbon::today('UTC');
        $backups = [];
        for ($i = 0, $n = max(1, $this->points); $i < $n; $i++) {
            $start = $today->copy()->subDays($i)->setTime(2, 0);
            $backups[] = [
                'external_id' => 'sim-'.$seed.'-'.$start->format('Ymd'),
                'status' => 'succeeded',
                'started_at' => $start->toIso8601String(),
                'finished_at' => $start->copy()->addMinutes(8)->toIso8601String(),
                // 50–450 MB deterministas, en bytes.
                'size_bytes' => (50 + (($seed + $i * 7) % 400)) * 1048576,
                'location' => 'simulado://'.$target.'/'.$start->format('Y-m-d'),
                'error' => null,
            ];
        }

        return ['ok' => true, 'backups' => $backups];
    }

    public function triggerBackup(string $target): array
    {
        $now = Carbon::now('UTC');

        return ['ok' => true, 'external_id' => 'sim-'.crc32($target).'-'.$now->format('YmdHis'), 'started_at' => $now->toIso8601String()];
    }
}
