<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain;

use InvalidArgumentException;

/** Fila dueña del texto (polimórfico sin FK: rich_text_versions.owner_type / owner_id). */
final readonly class RichTextOwner
{
    public const TYPES = ['notification_template', 'contract_template', 'contract_clause', 'kb_article', 'web_form', 'product', 'service_type'];

    public function __construct(public string $type, public string $id)
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("owner_type no permitido: {$type}");
        }
    }
}
