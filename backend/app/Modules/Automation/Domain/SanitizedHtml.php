<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

final readonly class SanitizedHtml
{
    /** @param list<string> $removed Qué se quitó (etiquetas, atributos, esquemas), sin repetidos. */
    public function __construct(public string $html, public array $removed = []) {}
}
