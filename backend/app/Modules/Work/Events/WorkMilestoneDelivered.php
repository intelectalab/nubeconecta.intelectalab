<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Un hito de proyecto a medida se entregó al cliente (RN-WRK-001 a RN-WRK-003). */
final class WorkMilestoneDelivered implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $organizationId, public readonly string $workProjectId, public readonly string $milestoneId) {}
}
