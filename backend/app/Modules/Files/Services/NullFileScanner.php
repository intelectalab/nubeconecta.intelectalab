<?php

declare(strict_types=1);

namespace App\Modules\Files\Services;

use App\Modules\Files\Contracts\FileScanner;

/**
 * Escáner nulo: el que se usa cuando el antivirus está desactivado
 * (`hub.files.scan.enabled` = false). No verifica nada.
 */
final class NullFileScanner implements FileScanner
{
    public function scan(string $absolutePath): string
    {
        return 'clean';
    }
}
