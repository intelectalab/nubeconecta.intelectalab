<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Todos los registros se procesaron (máquina 35: importing → completed). */
final class ExternalMigrationCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $migrationId,
        public readonly string $organizationId,
        public readonly int $imported = 0,
        public readonly int $skipped = 0,
        public readonly int $errors = 0,
    ) {}
}
