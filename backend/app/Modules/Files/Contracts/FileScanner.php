<?php

declare(strict_types=1);

namespace App\Modules\Files\Contracts;

/**
 * Antivirus de archivos subidos. El job de escaneo lo resuelve del contenedor;
 * la implementación concreta depende de `hub.files.scan` (ClamAV o nula).
 */
interface FileScanner
{
    /**
     * Escanea el archivo en la ruta absoluta dada.
     *
     * @return string Uno de: 'clean' (sin amenazas), 'infected' (positivo),
     *                'failed' (no se pudo verificar: motor caído, error de lectura…).
     */
    public function scan(string $absolutePath): string;
}
