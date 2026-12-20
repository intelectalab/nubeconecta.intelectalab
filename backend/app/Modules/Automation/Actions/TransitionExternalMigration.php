<?php

declare(strict_types=1);

namespace App\Modules\Automation\Actions;

use App\Modules\Automation\Domain\Events\ExternalMigrationAnalyzed;
use App\Modules\Automation\Domain\Events\ExternalMigrationCompleted;
use App\Modules\Automation\Domain\Events\ExternalMigrationDryRunReady;
use App\Modules\Automation\Domain\Events\ExternalMigrationFailed;
use App\Modules\Automation\Models\ExternalMigration;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * ÚNICA vía para cambiar `external_migrations.status` (regla 8, docs/03 §35).
 * Valida la transición, fija started_at/finished_at, audita y despacha el evento.
 */
final class TransitionExternalMigration
{
    /** desde → hacia permitidos (docs/03 §35). `completed` y `cancelled` son finales. */
    public const TRANSITIONS = [
        'draft' => ['analyzing', 'cancelled'],
        'analyzing' => ['mapped', 'failed'],
        'mapped' => ['analyzing', 'dry_run_ready', 'cancelled'],
        'dry_run_ready' => ['importing', 'cancelled'],
        'importing' => ['completed', 'failed'],
        'failed' => ['analyzing', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{reason?:?string, counts?:array<string,int>, mapping?:array<string,mixed>,
     *               report_file_id?:?string, rows_with_error?:int, imported?:int, skipped?:int, errors?:int}  $context
     */
    public function __invoke(ExternalMigration $migration, string $to, array $context = []): ExternalMigration
    {
        $event = DB::transaction(function () use ($migration, $to, $context): ?object {
            $locked = ExternalMigration::query()
                ->withoutGlobalScope('organization')
                ->whereKey($migration->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $from = (string) $locked->status;

            if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                throw InvalidExternalMigrationTransition::between($from, $to);
            }

            $now = now();
            $locked->status = $to;

            if (array_key_exists('counts', $context)) {
                $locked->counts = $context['counts'];
            }
            if (array_key_exists('mapping', $context)) {
                $locked->mapping = $context['mapping'];
            }
            if (array_key_exists('report_file_id', $context)) {
                $locked->report_file_id = $context['report_file_id'];
            }
            if (array_key_exists('reason', $context) && $context['reason']) {
                $locked->error_message = $to === 'failed' ? (string) $context['reason'] : $locked->error_message;
            }

            match ($to) {
                'analyzing', 'importing' => $locked->started_at ??= $now,
                'completed', 'failed', 'cancelled' => $locked->finished_at = $now,
                default => null,
            };
            $locked->save();

            $this->audit->record(
                'external_migration.'.$to,
                'external_migration',
                $locked->id,
                ['status' => $from],
                ['status' => $to],
                array_filter([
                    'reason' => $context['reason'] ?? null,
                    'counts' => $context['counts'] ?? null,
                ], static fn ($v) => $v !== null),
                null,
                null,
                $locked->organization_id,
            );

            $migration->setRawAttributes($locked->getAttributes(), true);

            return match ($to) {
                'mapped' => new ExternalMigrationAnalyzed($locked->id, $locked->organization_id, (array) $locked->counts),
                'dry_run_ready' => new ExternalMigrationDryRunReady($locked->id, $locked->organization_id, (int) ($context['rows_with_error'] ?? 0), $locked->report_file_id),
                'completed' => new ExternalMigrationCompleted($locked->id, $locked->organization_id, (int) ($context['imported'] ?? 0), (int) ($context['skipped'] ?? 0), (int) ($context['errors'] ?? 0)),
                'failed' => new ExternalMigrationFailed($locked->id, $locked->organization_id, (string) ($context['reason'] ?? 'error')),
                default => null,
            };
        });

        if ($event !== null) {
            event($event);
        }

        return $migration;
    }
}
