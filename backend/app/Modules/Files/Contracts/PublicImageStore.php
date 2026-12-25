<?php

declare(strict_types=1);

namespace App\Modules\Files\Contracts;

use Illuminate\Http\UploadedFile;

/** Imágenes que se muestran en una web pública (logotipo, fotos). Solo se sirven las subidas para ese fin. */
interface PublicImageStore
{
    /** Valida, reduce al lado máximo indicado, quita los metadatos y guarda. Devuelve el id. */
    public function store(UploadedFile $file, string $ownerType, string $ownerId, int $maxSide): string;

    /** ¿Es una imagen de ese tipo de dueño, de la organización de la sesión? */
    public function belongs(string $id, string $ownerType): bool;

    /** @return array{mime: string, stream: resource}|null */
    public function open(string $id, string $ownerType): ?array;
}
