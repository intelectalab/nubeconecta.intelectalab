<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Jobs;

use App\Modules\Monitoring\Models\Monitor;
use App\Modules\Monitoring\Services\MonitorProbe;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sondeo automático de monitores (cada minuto): prueba los activos vencidos de TODAS las
 * organizaciones y actualiza `status`/`last_checked_at`. Las transiciones quedan en la bitácora
 * y avisan a quien autorizó el monitor. Heartbeat es push y no se sondea aquí.
 */
final class RunMonitorChecks implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 55;

    private const LABELS = ['up' => 'operativo', 'down' => 'caído', 'degraded' => 'degradado', 'unknown' => 'sin datos', 'paused' => 'en pausa'];

    /** @return array{checked: int, changed: int, down: int} */
    public function handle(MonitorProbe $probe, UserNotifier $notifier, AuditLogger $audit, CurrentOrganization $org): array
    {
        $counts = ['checked' => 0, 'changed' => 0, 'down' => 0];
        $now = now();

        Monitor::withoutGlobalScopes()->where('is_active', true)
            ->whereNotIn('type', ['heartbeat', 'mail_reputation', 'external'])
            ->where(fn ($q) => $q->whereNull('last_checked_at')
                ->orWhereRaw("last_checked_at <= CAST(? AS timestamptz) - (interval_seconds * interval '1 second')", [$now->toIso8601String()]))
            ->chunkById(200, function ($monitors) use ($probe, $notifier, $audit, $org, &$counts): void {
                foreach ($monitors as $monitor) {
                    try {
                        $new = $probe->check($monitor);
                        $counts['checked']++;
                        if ($new === 'down') {
                            $counts['down']++;
                        }
                        if ($new !== null && $new !== $monitor->status) {
                            $counts['changed']++;
                            $org->set($monitor->organization_id);
                            $this->recordChange($monitor, $new, $notifier, $audit);
                        }
                        // Persistencia directa: no sube `version` (no es una edición del usuario).
                        DB::table('monitors')->where('id', $monitor->id)->update([
                            'status' => $new ?? $monitor->status, 'last_checked_at' => now(), 'updated_at' => now(),
                        ]);
                    } catch (Throwable $e) {
                        report($e); // un monitor con fallo no aborta el resto
                    }
                }
            });

        return $counts;
    }

    private function recordChange(Monitor $monitor, string $new, UserNotifier $notifier, AuditLogger $audit): void
    {
        $audit->record('monitor.status_changed', 'monitor', $monitor->id, ['status' => $monitor->status], ['status' => $new], ['name' => $monitor->name]);
        if ($monitor->authorized_by) {
            $notifier->toUser($monitor->organization_id, (string) $monitor->authorized_by, 'monitor.'.$new,
                'Cambió el estado de un monitor', "{$monitor->name}: ".(self::LABELS[$new] ?? $new), '#monitoreo');
        }
    }
}
