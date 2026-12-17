<?php

declare(strict_types=1);

namespace App\Modules\Automation\Contracts;

use App\Models\User;
use App\Modules\Automation\Domain\RichTextOwner;

/** Guarda versiones de solo inserción de un texto enriquecido; otros módulos solo usan este contrato. */
interface RichTextVersions
{
    /**
     * Sanea y guarda una versión nueva. Devuelve los datos de la versión creada.
     *
     * @return array{id: string, version_number: int, html: string, html_sha256: string, sanitizer_profile: string, removed: list<string>}
     */
    public function saveVersion(
        RichTextOwner $owner,
        string $field,
        string $rawHtml,
        User $actor,
        string $locale = 'es',
        ?string $changeSummary = null,
        ?string $restoredFromId = null,
    ): array;
}
