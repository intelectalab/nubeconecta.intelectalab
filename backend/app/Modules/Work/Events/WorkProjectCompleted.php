<?php

declare(strict_types=1);

namespace App\Modules\Work\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Todos los hitos del proyecto a medida quedaron aceptados o descartados: el proyecto se completó (RN-WRK-004). */
final class WorkProjectCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $organizationId, public readonly string $workProjectId) {}
}
