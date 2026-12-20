<?php

declare(strict_types=1);

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Actions\TransitionExternalMigration;
use App\Modules\Automation\Contracts\MigrationTarget;
use App\Modules\Automation\Models\ExternalMigration;
use App\Modules\Automation\Models\ExternalMigrationItem;
use App\Modules\Automation\Services\MigrationReportWriter;
use App\Modules\Automation\Services\Readers\ExternalSourceReaderFactory;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Ejecuta una migración desde otro sistema en uno de tres modos (máquina 35):
 *  - analyze: lee el origen, conteos por entidad y mapeo propuesto (→ mapped).
 *  - dry_run: simula sin escribir, reporte de errores por registro (→ dry_run_ready).
 *  - import:  importa por lotes, reanudable e idempotente (→ completed).
 * Cola `imports`.
 */
final class RunExternalMigration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $migrationId,
        public readonly string $mode,
    ) {
        $this->onQueue('imports');
    }

    public function handle(
        ExternalSourceReaderFactory $readers,
        TransitionExternalMigration $transition,
        MigrationReportWriter $reports,
        MigrationTarget $target,
        SettingsReader $settings,
    ): void {
        $migration = ExternalMigration::query()
            ->withoutGlobalScope('organization')
            ->whereKey($this->migrationId)
            ->first();
        if ($migration === null) {
            return;
        }

        try {
            $reader = $readers->for($migration);

            match ($this->mode) {
                'analyze' => $this->analyze($migration, $reader, $transition),
                'dry_run' => $this->dryRun($migration, $reader, $transition, $reports),
                'import' => $this->import($migration, $reader, $transition, $target, $settings),
                default => throw new \InvalidArgumentException("Modo de migración desconocido: {$this->mode}"),
            };
        } catch (Throwable $e) {
            // analyzing/importing → failed; mapped (dry-run) → failed también.
            $from = (string) $migration->fresh()?->status;
            if (in_array($from, ['analyzing', 'importing', 'mapped'], true)
                && in_array('failed', TransitionExternalMigration::TRANSITIONS[$from] ?? [], true)) {
                $transition($migration, 'failed', ['reason' => $e->getMessage()]);
            }
            throw $e;
        }
    }

    private function analyze(ExternalMigration $migration, $reader, TransitionExternalMigration $transition): void
    {
        $result = $reader->analyze($migration);
        $transition($migration, 'mapped', [
            'counts' => $result['counts'] ?? [],
            'mapping' => $result['mapping'] ?? [],
        ]);
    }

    private function dryRun(ExternalMigration $migration, $reader, TransitionExternalMigration $transition, MigrationReportWriter $reports): void
    {
        $errors = [['entity', 'external_id', 'error']];
        $rowsWithError = 0;

        foreach ((array) $migration->entities as $entity) {
            foreach ($reader->records($migration, (string) $entity) as $record) {
                $problem = $this->validate((string) $entity, $record['data']);
                if ($problem !== null) {
                    $rowsWithError++;
                    $errors[] = [(string) $entity, (string) $record['external_id'], $problem];
                }
            }
        }

        $csv = implode("\n", array_map(
            static fn (array $row) => implode(',', array_map(static fn ($c) => '"'.str_replace('"', '""', (string) $c).'"', $row)),
            $errors
        ));
        $reportFileId = $reports->writeCsv($migration->organization_id, 'reporte-simulacion.csv', $csv);

        $transition($migration, 'dry_run_ready', [
            'report_file_id' => $reportFileId,
            'rows_with_error' => $rowsWithError,
        ]);
    }

    private function import(ExternalMigration $migration, $reader, TransitionExternalMigration $transition, MigrationTarget $target, SettingsReader $settings): void
    {
        // Re-entrega del job sobre una migración ya completada (reintento de cola):
        // se vuelve a recorrer la cola de items —idempotente por la restricción única—
        // pero no se transiciona de nuevo (completed es estado terminal).
        $alreadyCompleted = $migration->status === 'completed';
        // El ajuste se lee en el contexto de la organización de la migración (su herencia
        // global→marca→…): en una cola real el contexto por defecto no es el del inquilino.
        $batchSize = max(1, app(\App\Shared\Organization\CurrentOrganization::class)->runAs(
            $migration->organization_id,
            fn () => $settings->int('automation.external_migration.batch_size', 500),
        ));
        $imported = $skipped = $errors = 0;
        $processed = 0;

        foreach ((array) $migration->entities as $entity) {
            foreach ($reader->records($migration, (string) $entity) as $record) {
                $item = ExternalMigrationItem::query()
                    ->withoutGlobalScope('organization')
                    ->where('external_migration_id', $migration->id)
                    ->where('entity', (string) $entity)
                    ->where('external_id', (string) $record['external_id'])
                    ->first();

                if ($item !== null && $item->status === 'imported') {
                    $imported++; // ya importado en una corrida anterior: idempotente
                    continue;
                }

                if ($item === null) {
                    $item = new ExternalMigrationItem;
                    $item->forceFill([
                        'organization_id' => $migration->organization_id,
                        'external_migration_id' => $migration->id,
                        'entity' => (string) $entity,
                        'external_id' => (string) $record['external_id'],
                    ]);
                }
                $item->payload_sha256 = $record['sha256'] ?? null;

                try {
                    $outcome = $target->import($migration, (string) $entity, $record['data']);
                    $status = $outcome['status'] ?? 'skipped';
                    $item->forceFill([
                        'status' => $status,
                        'target_table' => $outcome['target_table'] ?? null,
                        'target_id' => $outcome['target_id'] ?? null,
                        'error_message' => $outcome['message'] ?? null,
                    ]);
                    match ($status) {
                        'imported' => $imported++,
                        'error' => $errors++,
                        default => $skipped++,
                    };
                } catch (Throwable $e) {
                    $item->forceFill(['status' => 'error', 'error_message' => $e->getMessage()]);
                    $errors++;
                }
                $item->save();

                $processed++;
                if ($processed % $batchSize === 0) {
                    // Punto natural de lote; en cola grande se podría re-despachar.
                }
            }
        }

        if (! $alreadyCompleted) {
            $transition($migration, 'completed', [
                'imported' => $imported,
                'skipped' => $skipped,
                'errors' => $errors,
            ]);
        }
    }

    /** Validación mínima por entidad para la simulación; devuelve el problema o null. */
    private function validate(string $entity, array $data): ?string
    {
        $need = static function (array $data, array $keys): bool {
            foreach ($keys as $k) {
                if (isset($data[$k]) && trim((string) $data[$k]) !== '') {
                    return true;
                }
            }

            return false;
        };

        return match ($entity) {
            'customers' => $need($data, ['legal_name', 'name', 'razon_social'])
                ? null : 'Falta el nombre o razón social del cliente.',
            'contacts' => $need($data, ['email', 'correo'])
                ? null : 'Falta el correo del contacto.',
            'services' => $need($data, ['product', 'plan', 'producto'])
                ? null : 'Falta el producto o plan del servicio.',
            'domains' => $need($data, ['domain', 'dominio', 'name'])
                ? null : 'Falta el nombre del dominio.',
            'invoices' => $need($data, ['number', 'numero', 'total'])
                ? null : 'Falta el número o el total de la factura.',
            default => null,
        };
    }
}
