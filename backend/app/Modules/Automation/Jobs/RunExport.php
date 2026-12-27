<?php

declare(strict_types=1);

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Actions\TransitionExport;
use App\Modules\Automation\Contracts\ReportExporter;
use App\Modules\Automation\Domain\Events\ExportReady;
use App\Modules\Automation\Models\Export;
use App\Modules\Automation\Services\ReportExporterRegistry;
use App\Modules\Files\Models\File;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Genera el archivo de una exportación (cola `default`, M-AUT §9). Todo corre con la
 * organización dueña de la fila. Idempotente: solo toma exportaciones en `queued`.
 */
final class RunExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const GENERIC_ERROR = 'No se pudo generar la exportación. Vuelve a pedirla desde el listado.';

    public function __construct(public readonly string $exportId) {}

    public function handle(
        CurrentOrganization $organization,
        ReportExporterRegistry $registry,
        TransitionExport $transition,
        SettingsReader $settings,
    ): void {
        $this->inOwnerOrganization($organization, function () use ($registry, $transition, $settings): void {
            $export = DB::transaction(function () use ($transition): ?Export {
                $export = Export::query()->lockForUpdate()->find($this->exportId);
                if ($export === null || $export->status !== 'queued') {
                    return null;
                }
                $transition($export, 'running');

                return $export;
            });
            if ($export === null) {
                return;
            }

            try {
                $exporter = $registry->find($export->report)
                    ?? throw new RuntimeException("No hay generador para el reporte {$export->report}.");
                $this->generate($export, $exporter, $transition, $settings);
            } catch (ExportLimitExceeded $e) {
                $transition($export, 'failed', ['error' => $e->getMessage()]);
            } catch (Throwable $e) {
                report($e);   // el detalle técnico queda en el log, no en la fila que ve el usuario
                $transition($export->refresh(), 'failed', ['error' => self::GENERIC_ERROR]);
            }
        });
    }

    /** El proceso murió (tiempo agotado, memoria): la fila no puede quedarse en `running`. */
    public function failed(?Throwable $exception): void
    {
        $this->inOwnerOrganization(app(CurrentOrganization::class), function (): void {
            $export = Export::query()->find($this->exportId);
            if ($export !== null && in_array($export->status, ['queued', 'running'], true)) {
                app(TransitionExport::class)($export, 'failed', ['error' => self::GENERIC_ERROR]);
            }
        });
    }

    private function inOwnerOrganization(CurrentOrganization $organization, callable $callback): void
    {
        $owner = Platform::crossOrg(
            fn () => Export::query()->withoutGlobalScope('organization')->whereKey($this->exportId)->value('organization_id'),
        );
        if ($owner !== null) {
            $organization->runAs((string) $owner, $callback);
        }
    }

    private function generate(Export $export, ReportExporter $exporter, TransitionExport $transition, SettingsReader $settings): void
    {
        $maxRows = $settings->int('automation.export.max_rows', 50000);
        $ttlHours = max(1, $settings->int('automation.export.link_ttl_hours', 24));

        $tmp = tempnam(sys_get_temp_dir(), 'export-');
        if ($tmp === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal.');
        }

        try {
            $this->writeCsv($tmp, $exporter, (array) $export->filters, $maxRows);

            $disk = (string) config('hub.files.disk', 'local');
            $path = sprintf('organizations/%s/exports/%s.csv', $export->organization_id, (string) Str::uuid7());
            $stream = fopen($tmp, 'rb');
            try {
                if (! Storage::disk($disk)->put($path, $stream, ['visibility' => 'private'])) {
                    throw new RuntimeException('No se pudo guardar la exportación.');
                }
            } finally {
                fclose($stream);
            }

            try {
                DB::transaction(function () use ($export, $transition, $disk, $path, $tmp, $ttlHours): void {
                    $expiresAt = now()->addHours($ttlHours);
                    $file = new File;
                    $file->forceFill([
                        'organization_id' => $export->organization_id,
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => sprintf('%s-%s.csv', $export->report, now()->format('Ymd-His')),
                        'mime_type' => 'text/csv',
                        'size_bytes' => (int) filesize($tmp),
                        'checksum_sha256' => hash_file('sha256', $tmp),
                        'scan_status' => 'clean',   // lo generó el sistema
                        'visibility' => 'internal',
                        'retention_until' => $expiresAt->toDateString(),
                        'created_by' => $export->created_by,
                        'updated_by' => $export->created_by,
                    ])->save();

                    $transition($export, 'completed', ['file_id' => $file->id, 'expires_at' => $expiresAt]);
                });
            } catch (Throwable $e) {
                Storage::disk($disk)->delete($path);
                throw $e;
            }
        } finally {
            @unlink($tmp);
        }

        event(new ExportReady((string) $export->id, (string) $export->organization_id));
    }

    /** @param array<string, mixed> $filters */
    private function writeCsv(string $target, ReportExporter $exporter, array $filters, int $maxRows): void
    {
        $handle = fopen($target, 'wb');
        try {
            fwrite($handle, "\xEF\xBB\xBF");   // BOM: Excel reconoce UTF-8
            fputcsv($handle, $exporter->headers(), ',', '"', '');
            $count = 0;
            foreach ($exporter->rows($filters) as $row) {
                if (++$count > $maxRows) {
                    throw new ExportLimitExceeded("El resultado supera el máximo de {$maxRows} filas. Aplica más filtros y vuelve a exportar.");
                }
                fputcsv($handle, array_map($this->neutralizeFormula(...), $row), ',', '"', '');
            }
        } finally {
            fclose($handle);
        }
    }

    /** Evita que una hoja de cálculo ejecute como fórmula un texto escrito por un tercero. */
    private function neutralizeFormula(string $cell): string
    {
        return $cell !== '' && str_contains("=+-@\t\r", $cell[0]) ? "'".$cell : $cell;
    }
}
