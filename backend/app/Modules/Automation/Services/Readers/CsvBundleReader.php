<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services\Readers;

use App\Modules\Automation\Contracts\ExternalSourceReader;
use App\Modules\Automation\Models\ExternalMigration;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Paquete CSV (historia 504): el archivo subido es un ZIP con un `<entidad>.csv`
 * por entidad (customers.csv, contacts.csv, services.csv, domains.csv,
 * invoices.csv, payments.csv, tickets.csv). Cada CSV trae su fila de cabecera.
 * Origen agnóstico del sistema: sirve de puente para cualquier proveedor.
 */
final class CsvBundleReader implements ExternalSourceReader
{
    public function supports(ExternalMigration $migration): bool
    {
        return $migration->source_kind === 'csv_bundle'
            || ($migration->source_system === 'csv');
    }

    public function analyze(ExternalMigration $migration): array
    {
        $counts = [];
        $mapping = [];
        foreach ((array) $migration->entities as $entity) {
            $rows = $this->rowsFor($migration, (string) $entity);
            $counts[$entity] = count($rows);
            // Mapeo propuesto: columnas detectadas en la cabecera, para que el
            // administrador complete productos, estados y monedas (RN-AUT-020).
            $mapping[$entity] = ['columns' => $rows === [] ? [] : array_keys($rows[0]['data'])];
        }

        return ['counts' => $counts, 'mapping' => $mapping];
    }

    public function records(ExternalMigration $migration, string $entity): iterable
    {
        yield from $this->rowsFor($migration, $entity);
    }

    /**
     * @return list<array{external_id:string, data:array<string,string>, sha256:string}>
     */
    private function rowsFor(ExternalMigration $migration, string $entity): array
    {
        $zip = $this->openZip($migration);
        try {
            $name = $entity.'.csv';
            $raw = $zip->getFromName($name);
            if ($raw === false) {
                return []; // el paquete no trae esa entidad
            }

            // Se parsea el CSV completo con fgetcsv (no línea a línea): así un campo
            // entrecomillado con saltos de línea —una dirección o nota— no parte la fila.
            $raw = ltrim($raw, "\xEF\xBB\xBF"); // quita el BOM UTF-8 si lo trae
            $handle = fopen('php://temp', 'r+');
            fwrite($handle, $raw);
            rewind($handle);

            try {
                $header = fgetcsv($handle);
                if (! is_array($header) || $header === [null]) {
                    return [];
                }
                $header = array_map(static fn ($h) => trim((string) $h), $header);

                $out = [];
                $i = 0;
                while (($cols = fgetcsv($handle)) !== false) {
                    // fgetcsv devuelve [null] en una línea en blanco: se omite.
                    if (! is_array($cols) || $cols === [null]) {
                        continue;
                    }
                    $i++;
                    $data = [];
                    foreach ($header as $idx => $key) {
                        $data[$key] = isset($cols[$idx]) ? trim((string) $cols[$idx]) : '';
                    }
                    // id externo: columna id/external_id si existe; si no, el número de fila.
                    $externalId = $data['external_id'] ?? $data['id'] ?? ('row-'.$i);
                    $out[] = [
                        'external_id' => (string) $externalId,
                        'data' => $data,
                        'sha256' => hash('sha256', json_encode($data) ?: ''),
                    ];
                }

                return $out;
            } finally {
                fclose($handle);
            }
        } finally {
            $zip->close();
        }
    }

    private function openZip(ExternalMigration $migration): \ZipArchive
    {
        if ($migration->file_id === null) {
            throw ProblemException::validation(['file_id' => ['La migración por CSV exige un archivo.']]);
        }
        $file = DB::table('files')
            ->where('id', $migration->file_id)
            ->where('organization_id', $migration->organization_id)
            ->whereNull('deleted_at')
            ->first();
        if ($file === null) {
            throw ProblemException::validation(['file_id' => ['El archivo de la migración no existe.']]);
        }
        $bytes = Storage::disk($file->disk)->get($file->path);
        if ($bytes === null) {
            throw new \RuntimeException('No se pudo leer el archivo de la migración.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'migcsv');
        if ($tmp === false) {
            throw new \RuntimeException('No se pudo preparar el archivo de la migración.');
        }
        file_put_contents($tmp, $bytes);

        $zip = new \ZipArchive;
        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            throw ProblemException::validation(['file_id' => ['El archivo debe ser un ZIP con un CSV por entidad.']]);
        }

        return $zip;
    }
}
