<?php

declare(strict_types=1);

namespace App\Modules\Support\Jobs;

use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Support\Models\SlaPolicy;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Services\SlaService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Evaluación periódica de SLA (M-HLP §9): por cada ticket abierto con política
 * asignada marca el incumplimiento y notifica al warn % y al 100 % (primera
 * respuesta y solución), sin repetir una alerta ya emitida. Las notificaciones
 * van a `alert_recipients` de la política y al responsable del ticket.
 */
final class CheckSlaBreaches implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 1800;

    private const METRIC_LABELS = ['first_response' => 'primera respuesta', 'resolution' => 'solución'];

    private const LEVEL_LABELS = ['warn' => 'por vencer', 'breach' => 'incumplido'];

    /** @return array{evaluated: int, breached: int, alerts: int} */
    public function handle(SlaService $sla, UserNotifier $notifier): array
    {
        $now = CarbonImmutable::now();
        $recipientsByPolicy = SlaPolicy::query()->get(['id', 'alert_recipients'])
            ->mapWithKeys(fn (SlaPolicy $p) => [$p->id => array_values(array_filter((array) $p->alert_recipients, 'is_string'))])->all();
        $counts = ['evaluated' => 0, 'breached' => 0, 'alerts' => 0];

        Ticket::query()->whereNotNull('sla_policy_id')->whereNotIn('status', SlaService::CLOSED_STATES)
            ->orderBy('id')
            ->chunkById(200, function ($tickets) use ($sla, $notifier, $now, $recipientsByPolicy, &$counts): void {
                foreach ($tickets as $ticket) {
                    $counts['evaluated']++;
                    $alerts = $sla->evaluate($ticket, $now);
                    if ($ticket->isDirty(['sla_breached', 'custom'])) {
                        if ($ticket->isDirty('sla_breached') && $ticket->sla_breached) {
                            $counts['breached']++;
                        }
                        // Persistencia directa: no sube `version` (no es una edición del usuario).
                        DB::table('tickets')->where('id', $ticket->id)->update([
                            'sla_breached' => $ticket->sla_breached,
                            'custom' => json_encode($ticket->custom, JSON_THROW_ON_ERROR),
                            'updated_at' => $now,
                        ]);
                    }
                    foreach ($alerts as $alert) {
                        $counts['alerts']++;
                        $this->notify($notifier, $ticket, $alert, $recipientsByPolicy[$ticket->sla_policy_id] ?? []);
                    }
                }
            });

        return $counts;
    }

    /**
     * @param  array{key: string, metric: string, level: string}  $alert
     * @param  list<string>  $recipients
     */
    private function notify(UserNotifier $notifier, Ticket $ticket, array $alert, array $recipients): void
    {
        $metric = self::METRIC_LABELS[$alert['metric']] ?? $alert['metric'];
        $level = self::LEVEL_LABELS[$alert['level']] ?? $alert['level'];
        $title = $alert['level'] === 'breach' ? 'SLA incumplido' : 'SLA por vencer';
        $body = "{$ticket->number} · {$ticket->subject} — {$metric} {$level}";
        $link = '#tickets/'.$ticket->number;
        $targets = array_values(array_unique(array_filter([...$recipients, $ticket->assignee_id])));
        foreach ($targets as $userId) {
            $notifier->toUser($ticket->organization_id, (string) $userId, 'sla.'.$alert['level'], $title, $body, $link);
        }
    }
}
