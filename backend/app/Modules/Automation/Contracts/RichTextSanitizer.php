<?php

declare(strict_types=1);

namespace App\Modules\Automation\Contracts;

use App\Modules\Automation\Domain\SanitizedHtml;

/** Saneador único del HTML enriquecido (RN-AUT-001). Todo módulo pasa por aquí antes de guardar HTML. */
interface RichTextSanitizer
{
    public function sanitize(string $html): SanitizedHtml;

    /** Huella de la lista de etiquetas, atributos y esquemas vigente (columna sanitizer_profile). */
    public function profile(): string;
}
