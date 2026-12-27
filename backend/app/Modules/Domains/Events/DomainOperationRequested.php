<?php

declare(strict_types=1);

namespace App\Modules\Domains\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Evento de dominio de la máquina de estados de domain_operations (docs/03 §13). */
final class DomainOperationRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $operationId,
        public readonly string $domainId,
        public readonly string $type,
    ) {}
}
