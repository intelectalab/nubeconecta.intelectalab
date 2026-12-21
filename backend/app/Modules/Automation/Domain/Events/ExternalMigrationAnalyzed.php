<?php

declare(strict_types=1);

namespace App\Modules\Automation\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** El origen se leyó y se propuso el mapeo (máquina 35: analyzing → mapped). */
final class ExternalMigrationAnalyzed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param array<string,int> $counts */
    public function __construct(
        public readonly string $migrationId,
        public readonly string $organizationId,
        public readonly array $counts = [],
    ) {}
}
