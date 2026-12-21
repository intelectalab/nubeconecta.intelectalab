<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Propuesta de proyecto aceptada: ya existe su proyecto de trabajo con un hito por fase (RN-SAL-014). */
final class ProjectQuoteAccepted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly string $organizationId, public readonly string $quoteId, public readonly string $workProjectId) {}
}
