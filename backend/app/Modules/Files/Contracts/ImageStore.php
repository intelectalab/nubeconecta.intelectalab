<?php

declare(strict_types=1);

namespace App\Modules\Files\Contracts;

use Illuminate\Http\UploadedFile;

/** Guarda imágenes propias para otros módulos (p. ej. el editor enriquecido) sin exponer el modelo File. */
interface ImageStore
{
    /**
     * Valida que sea una imagen dentro del tamaño máximo y la guarda en `files` (pendiente de antivirus).
     *
     * @return array<string, mixed> Datos públicos del archivo (id, original_name, mime_type, size_bytes, scan_status, url…)
     */
    public function storeImage(UploadedFile $file, int $maxBytes): array;
}
