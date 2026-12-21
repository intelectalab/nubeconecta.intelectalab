<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda el reporte (CSV) de una simulación o importación en el disco de archivos
 * y registra su fila en `files`, devolviendo el file_id. Replica la convención de
 * rutas de FileService sin cruzar la frontera del módulo Files.
 */
final class MigrationReportWriter
{
    public function writeCsv(string $organizationId, string $originalName, string $csv): string
    {
        $disk = (string) config('hub.files.disk', env('FILES_DISK', 'local'));
        $path = sprintf('organizations/%s/migration-report/%s.csv', $organizationId, (string) Str::uuid7());
        if (! Storage::disk($disk)->put($path, $csv, ['visibility' => 'private'])) {
            throw new \RuntimeException('No se pudo guardar el reporte de la migración.');
        }

        $id = (string) Str::uuid7();
        DB::table('files')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $originalName,
            'mime_type' => 'text/csv',
            'size_bytes' => strlen($csv),
            'checksum_sha256' => hash('sha256', $csv),
            'scan_status' => 'clean',
            'visibility' => 'internal',
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
