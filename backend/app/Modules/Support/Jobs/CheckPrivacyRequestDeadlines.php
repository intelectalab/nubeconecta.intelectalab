<?php

declare(strict_types=1);

namespace App\Modules\Support\Jobs;

use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Support\Models\PrivacyRequest;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Vigila el plazo legal (Ley 29733) de las solicitudes ARCO abiertas: alerta a
 * quienes pueden responderlas cuando están por vencer y cuando vencen, una sola
 * vez por etapa (dedupe por auditoría). No cierra ni anonimiza nada: solo avisa,
 * para que un humano verifique la identidad y responda a tiempo.
 */
final class CheckPrivacyRequestDeadlines implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    private const OPEN_STATES = ['received', 'in_progress'];

    private const PERMISSION = 'complaints.privacy_request.update';

    /** @return array{evaluated: int, due_soon: int, overdue: int, alerts: int} */
    public function handle(UserNotifier $notifier, AuditLogger $audit): array
    {
        $now = CarbonImmutable::now();
        $warnDays = max(1, (int) config('hub.privacy.arco_warn_days', 3));
        $counts = ['evaluated' => 0, 'due_soon' => 0, 'overdue' => 0, 'alerts' => 0];

        PrivacyRequest::query()->whereIn('status', self::OPEN_STATES)->orderBy('id')
            ->chunkById(200, function ($requests) use ($notifier, $audit, $now, $warnDays, &$counts): void {
                foreach ($requests as $record) {
                    $counts['evaluated']++;
                    $due = CarbonImmutable::parse($record->due_at);
                    $stage = match (true) {
                        $now->greaterThanOrEqualTo($due) => 'overdue',
                        $now->greaterThanOrEqualTo($due->subDays($warnDays)) => 'due_soon',
                        default => null,
                    };
                    if ($stage === null) {
                        continue;
                    }
                    $counts[$stage]++;
                    if ($this->alreadyAlerted($record->organization_id, $record->id, $stage)) {
                        continue;
                    }
                    $counts['alerts']++;
                    $this->alert($notifier, $audit, $record, $stage, $due);
                }
            });

        return $counts;
    }

    private function alreadyAlerted(string $org, string $id, string $stage): bool
    {
        return DB::table('audit_events')
            ->where('organization_id', $org)
            ->where('action', 'privacy_request.deadline_alert')
            ->where('entity_id', $id)
            ->where('metadata->stage', $stage)
            ->exists();
    }

    private function alert(UserNotifier $notifier, AuditLogger $audit, PrivacyRequest $record, string $stage, CarbonImmutable $due): void
    {
        $date = $due->format('d/m/Y');
        [$title, $body] = $stage === 'overdue'
            ? ['Solicitud de datos VENCIDA', "{$record->code} venció el {$date}. Responde cuanto antes."]
            : ['Solicitud de datos por vencer', "{$record->code} vence el {$date}."];

        $notifier->toPermission((string) $record->organization_id, self::PERMISSION, 'privacy.'.$stage, $title, $body, '#privacidad');
        $audit->record('privacy_request.deadline_alert', 'privacy_request', $record->id, null, null,
            ['stage' => $stage, 'due_at' => $due->toIso8601String()], $record->customer_id, ['type' => 'system'], (string) $record->organization_id);
    }
}
