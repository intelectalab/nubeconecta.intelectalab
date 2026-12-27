<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain\Events;

/** Una exportación terminó y su archivo está disponible (M-AUT §9). */
final class ExportReady
{
    public function __construct(
        public readonly string $exportId,
        public readonly string $organizationId,
    ) {}
}
