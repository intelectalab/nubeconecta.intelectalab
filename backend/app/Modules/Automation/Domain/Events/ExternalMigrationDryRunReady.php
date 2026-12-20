<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** La simulación terminó sin errores bloqueantes (máquina 35: mapped → dry_run_ready). */
final class ExternalMigrationDryRunReady implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $migrationId,
        public readonly string $organizationId,
        public readonly int $rowsWithError = 0,
        public readonly ?string $reportFileId = null,
    ) {}
}
