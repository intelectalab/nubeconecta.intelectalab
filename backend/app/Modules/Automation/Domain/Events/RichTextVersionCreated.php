<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class RichTextVersionCreated
{
    use Dispatchable;

    public function __construct(
        public readonly string $versionId,
        public readonly string $ownerType,
        public readonly string $ownerId,
        public readonly string $field,
        public readonly int $versionNumber,
    ) {}
}
