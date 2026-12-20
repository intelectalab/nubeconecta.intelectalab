<?php

declare(strict_types=1);

namespace App\Modules\Files\Jobs;

use App\Modules\Files\Contracts\FileScanner;
use App\Modules\Files\Models\File;
use App\Modules\Files\Services\FileService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Escanea un archivo ya subido (scan_status=pending) con el antivirus configurado
 * y lo marca clean/infected/failed. Si es 'infected' borra el binario del disco
 * (la fila se conserva con su estado para la bitácora). Reintenta ante fallos
 * transitorios del motor; agotados, queda 'failed'. Corre en la cola `default`
 * (vigilada por Horizon).
 */
final class ScanUploadedFile implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly string $fileId,
        public readonly string $organizationId,
    ) {}

    public function handle(FileScanner $scanner, FileService $files, CurrentOrganization $organization): void
    {
        $organization->set($this->organizationId);

        $file = File::query()->find($this->fileId);
        if ($file === null || $file->scan_status !== 'pending') {
            return; // ya borrado o ya escaneado
        }

        $disk = Storage::disk((string) $file->disk);
        $tmp = tempnam(sys_get_temp_dir(), 'hubscan_');
        if ($tmp === false) {
            $files->markScanned($file, 'failed');

            return;
        }

        $status = 'failed';
        try {
            $stream = $disk->readStream($file->path);
            if ($stream !== null) {
                $out = fopen($tmp, 'wb');
                if ($out !== false) {
                    stream_copy_to_stream($stream, $out);
                    fclose($out);
                    $status = $scanner->scan($tmp);
                }
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } catch (Throwable $e) {
            Log::warning('No se pudo escanear el archivo', ['file' => $this->fileId, 'error' => $e->getMessage()]);
            $status = 'failed';
        } finally {
            @unlink($tmp);
        }

        $files->markScanned($file, $status);

        if ($status === 'infected') {
            try {
                $disk->delete($file->path);
            } catch (Throwable) {
                // El estado 'infected' ya impide entregarlo; el binario se purga en el barrido de retención.
            }
        }
    }
}
