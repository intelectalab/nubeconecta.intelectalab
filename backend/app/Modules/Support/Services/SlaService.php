<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Settings\Services\BusinessCalendar;
use App\Modules\Support\Models\SlaPolicy;
use App\Modules\Support\Models\Ticket;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Reloj de SLA del help desk (M-HLP): al crear un ticket le fija la política
 * general vigente y calcula el vencimiento de primera respuesta y de solución en
 * TIEMPO HÁBIL; en los estados de espera pausa el reloj; y `evaluate()` (lo llama
 * el job diario) marca el incumplimiento y decide las alertas al warn % y al 100 %.
 *
 * Sin política general activa, sin objetivo para la prioridad o sin horario
 * configurado, no se computa SLA: el ticket queda sin vencimientos (no-op). Las
 * pausas se cuentan en minutos de reloj (no hábiles): el vencimiento efectivo se
 * corre esa cantidad.
 */
final class SlaService
{
    /** Estados que detienen el reloj (a la espera de un tercero). */
    public const PAUSE_STATES = ['waiting_customer', 'waiting_provider'];

    /** Estados en los que el ticket ya no consume SLA. */
    public const CLOSED_STATES = ['resolved', 'closed'];

    public function __construct(private readonly BusinessCalendar $calendar) {}

    /** Fija política y vencimientos al crear el ticket. Idempotente: no pisa una política ya puesta. */
    public function applyOnCreate(Ticket $ticket): void
    {
        if ($ticket->sla_policy_id !== null) {
            return;
        }
        $policy = $this->policy();
        $target = $policy?->targets->firstWhere('priority', $ticket->priority);
        if ($policy === null || $target === null) {
            return;
        }
        $start = CarbonImmutable::instance($ticket->created_at ?? CarbonImmutable::now());
        try {
            $firstResponse = $this->calendar->addBusinessMinutes($start, (int) $target->first_response_minutes, $policy->holiday_country, $policy->business_calendar);
            $resolution = $this->calendar->addBusinessMinutes($start, (int) $target->resolution_minutes, $policy->holiday_country, $policy->business_calendar);
        } catch (RuntimeException) {
            // Calendario sin horario: el negocio aún no lo define. Sin SLA.
            return;
        }
        $ticket->forceFill([
            'sla_policy_id' => $policy->id,
            'first_response_due_at' => $firstResponse,
            'resolution_due_at' => $resolution,
        ])->save();
    }

    /** Pausa o reanuda el reloj según el cambio de estado (mutación en memoria; el controlador guarda). */
    public function onStatusChange(Ticket $ticket, string $from, string $to): void
    {
        if ($ticket->sla_policy_id === null) {
            return;
        }
        $wasPaused = in_array($from, self::PAUSE_STATES, true);
        $isPaused = in_array($to, self::PAUSE_STATES, true);
        if (! $wasPaused && $isPaused) {
            $ticket->sla_paused_since ??= CarbonImmutable::now();
        } elseif ($wasPaused && ! $isPaused && $ticket->sla_paused_since !== null) {
            $ticket->sla_paused_minutes = (int) $ticket->sla_paused_minutes + (int) $ticket->sla_paused_since->diffInMinutes(CarbonImmutable::now());
            $ticket->sla_paused_since = null;
        }
    }

    /**
     * Evalúa un ticket contra su SLA. Marca `sla_breached` y registra en
     * `custom.sla_alerts` las alertas ya emitidas (sin repetir). Muta el modelo
     * (el job guarda) y devuelve las alertas nuevas que deben notificarse.
     *
     * @return list<array{key: string, metric: string, level: string}>
     */
    public function evaluate(Ticket $ticket, ?CarbonImmutable $now = null): array
    {
        if ($ticket->sla_policy_id === null || in_array($ticket->status, self::CLOSED_STATES, true)) {
            return [];
        }
        $now ??= CarbonImmutable::now();
        $warnPercent = (int) ($this->policyWarnPercent($ticket) ?? 75);
        $created = CarbonImmutable::instance($ticket->created_at ?? $now);
        $pausedMinutes = (int) $ticket->sla_paused_minutes + ($ticket->sla_paused_since !== null ? (int) $ticket->sla_paused_since->diffInMinutes($now) : 0);
        $fired = array_values(array_filter((array) ($ticket->custom['sla_alerts'] ?? []), 'is_string'));
        $new = [];

        $check = function (string $metric, ?CarbonInterface $due, bool $done) use ($created, $now, $pausedMinutes, $warnPercent, &$fired, &$new): bool {
            if ($due === null || $done) {
                return false;
            }
            $due = CarbonImmutable::instance($due);
            $effectiveDue = $due->addMinutes($pausedMinutes);
            $spanSeconds = max(1, (int) $created->diffInSeconds($due));
            $warnAt = $effectiveDue->subSeconds((int) round($spanSeconds * (100 - $warnPercent) / 100));
            foreach ([['level' => 'warn', 'at' => $warnAt], ['level' => 'breach', 'at' => $effectiveDue]] as $stage) {
                $key = "{$metric}_{$stage['level']}";
                if ($now->greaterThanOrEqualTo($stage['at']) && ! in_array($key, $fired, true)) {
                    $fired[] = $key;
                    $new[] = ['key' => $key, 'metric' => $metric, 'level' => $stage['level']];
                }
            }

            return $now->greaterThanOrEqualTo($effectiveDue);
        };

        $check('first_response', $ticket->first_response_due_at, $ticket->first_responded_at !== null);
        $resolutionBreached = $check('resolution', $ticket->resolution_due_at, false);

        if ($new !== []) {
            $ticket->custom = ['sla_alerts' => $fired] + (array) $ticket->custom;
        }
        if ($resolutionBreached && ! $ticket->sla_breached) {
            $ticket->sla_breached = true;
        }

        return $new;
    }

    private function policy(): ?SlaPolicy
    {
        return SlaPolicy::query()->where('scope_type', 'global')->where('is_active', true)->with('targets')->first();
    }

    private function policyWarnPercent(Ticket $ticket): ?int
    {
        return SlaPolicy::query()->whereKey($ticket->sla_policy_id)->value('warn_at_percent');
    }
}
