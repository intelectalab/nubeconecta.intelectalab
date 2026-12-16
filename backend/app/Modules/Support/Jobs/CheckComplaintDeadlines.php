<?php

declare(strict_types=1);

namespace App\Modules\Support\Jobs;

use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Models\Complaint;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Vigila el plazo legal de respuesta del Libro de Reclamaciones (INDECOPI) de las
 * hojas abiertas: alerta a quienes pueden responderlas en cada umbral previo
 * (complaints.alert_days_before, p. ej. 5 y 1 días antes, heredable por marca) y
 * cuando vencen, una sola vez por etapa (dedupe por auditoría). No cierra, no
 * anonimiza ni responde: solo avisa, para que un humano responda a tiempo.
 */
final class CheckComplaintDeadlines implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    private const OPEN_STATES = ['received', 'in_progress'];

    private const PERMISSION = 'complaints.complaint.update';

    /** @return array{evaluated: int, due_soon: int, overdue: int, alerts: int} */
    public function handle(UserNotifier $notifier, AuditLogger $audit, SettingsResolver $settings): array
    {
        $now = CarbonImmutable::now();
        $counts = ['evaluated' => 0, 'due_soon' => 0, 'overdue' => 0, 'alerts' => 0];

        Complaint::query()->whereIn('status', self::OPEN_STATES)->orderBy('id')
            ->chunkById(200, function ($complaints) use ($notifier, $audit, $settings, $now, &$counts): void {
                foreach ($complaints as $record) {
                    $counts['evaluated']++;
                    $due = CarbonImmutable::parse($record->due_at);
                    $stage = $this->stageFor($now, $due, $this->warnDays($settings, $record));
                    if ($stage === null) {
                        continue;
                    }
                    $counts[$stage === 'overdue' ? 'overdue' : 'due_soon']++;
                    if ($this->alreadyAlerted($record->organization_id, $record->id, $stage)) {
                        continue;
                    }
                    $counts['alerts']++;
                    $this->alert($notifier, $audit, $record, $stage, $due);
                }
            });

        return $counts;
    }

    /**
     * Umbrales de aviso en días antes del vencimiento, ordenados del más urgente al
     * menos (ascendente). Lee el ajuste heredable por marca; descarta no-positivos.
     *
     * @return list<int>
     */
    private function warnDays(SettingsResolver $settings, Complaint $record): array
    {
        $raw = $settings->get('complaints.alert_days_before', ['brand' => $record->brand_id]);
        $days = [];
        foreach (is_array($raw) ? $raw : [$raw] as $value) {
            $n = (int) $value;
            if ($n > 0) {
                $days[] = $n;
            }
        }
        sort($days);

        return array_values(array_unique($days)) ?: [1];
    }

    /**
     * Etapa más urgente aplicable y aún sin alertar: 'overdue', o 'warn_<n>' para el
     * umbral abierto más cercano al vencimiento. Null si está holgadamente en plazo.
     *
     * @param  list<int>  $warnDays
     */
    private function stageFor(CarbonImmutable $now, CarbonImmutable $due, array $warnDays): ?string
    {
        if ($now->greaterThanOrEqualTo($due)) {
            return 'overdue';
        }
        foreach ($warnDays as $n) { // ascendente: el menor n cuya ventana ya abrió = el más urgente
            if ($now->greaterThanOrEqualTo($due->subDays($n))) {
                return 'warn_'.$n;
            }
        }

        return null;
    }

    private function alreadyAlerted(string $org, string $id, string $stage): bool
    {
        return DB::table('audit_events')
            ->where('organization_id', $org)
            ->where('action', 'complaint.deadline_alert')
            ->where('entity_id', $id)
            ->where('metadata->stage', $stage)
            ->exists();
    }

    private function alert(UserNotifier $notifier, AuditLogger $audit, Complaint $record, string $stage, CarbonImmutable $due): void
    {
        $date = $due->format('d/m/Y');
        $overdue = $stage === 'overdue';
        [$type, $title, $body] = $overdue
            ? ['complaint.overdue', 'Hoja de reclamación VENCIDA', "{$record->code} venció el {$date}. Responde al consumidor cuanto antes."]
            : ['complaint.due_soon', 'Hoja de reclamación por vencer', "{$record->code} vence el {$date}. Responde al consumidor antes del plazo."];

        $notifier->toPermission((string) $record->organization_id, self::PERMISSION, $type, $title, $body, '#reclamos');
        $audit->record('complaint.deadline_alert', 'complaint', $record->id, null, null,
            ['stage' => $stage, 'due_at' => $due->toIso8601String()], $record->customer_id, ['type' => 'system'], (string) $record->organization_id);
    }
}
