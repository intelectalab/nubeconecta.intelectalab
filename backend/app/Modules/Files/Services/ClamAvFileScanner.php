<?php

declare(strict_types=1);

namespace App\Modules\Files\Services;

use App\Modules\Files\Contracts\FileScanner;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Escáner ClamAV por protocolo INSTREAM sobre TCP (clamd). No requiere montar el
 * archivo en el contenedor del antivirus: los bytes se envían por el socket en
 * trozos. Si clamd no está disponible o la respuesta no es concluyente devuelve
 * 'failed' (el job reintenta; solo 'infected' bloquea el archivo).
 */
final class ClamAvFileScanner implements FileScanner
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly int $timeout,
    ) {}

    public function scan(string $absolutePath): string
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return 'failed';
        }

        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, (float) $this->timeout);
        if ($socket === false) {
            fclose($handle);
            Log::warning('ClamAV no disponible para escanear', ['host' => $this->host, 'port' => $this->port, 'error' => $errstr]);

            return 'failed';
        }

        try {
            stream_set_timeout($socket, $this->timeout);
            // zINSTREAM: comando terminado en NUL; luego trozos <longitud BE 4 bytes><datos>; cierre con longitud 0.
            fwrite($socket, "zINSTREAM\0");
            while (! feof($handle)) {
                $chunk = fread($handle, 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                fwrite($socket, pack('N', strlen($chunk)));
                fwrite($socket, $chunk);
            }
            fwrite($socket, pack('N', 0));

            $response = '';
            while (! feof($socket)) {
                $buf = fread($socket, 4096);
                if ($buf === false || $buf === '') {
                    break;
                }
                $response .= $buf;
            }
            $response = trim(str_replace("\0", '', $response));
        } catch (Throwable $e) {
            Log::warning('Error al escanear con ClamAV', ['error' => $e->getMessage()]);

            return 'failed';
        } finally {
            fclose($handle);
            fclose($socket);
        }

        if ($response === '') {
            return 'failed';
        }
        if (str_contains($response, 'FOUND')) {
            return 'infected';
        }
        if (str_ends_with($response, 'OK')) {
            return 'clean';
        }

        // Respuestas tipo "... ERROR": no concluyente.
        Log::warning('Respuesta inesperada de ClamAV', ['response' => $response]);

        return 'failed';
    }
}
