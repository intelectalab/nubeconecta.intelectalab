<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** El origen es ilegible o hubo un error no recuperable (máquina 35: → failed). */
final class ExternalMigrationFailed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $migrationId,
        public readonly string $organizationId,
        public readonly string $reason,
    ) {}
}
