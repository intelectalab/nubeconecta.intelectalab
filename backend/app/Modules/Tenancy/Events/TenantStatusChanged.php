<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base de los eventos de dominio del ciclo de vida de una cuenta inquilina
 * (docs/03 §32). Los despacha únicamente TransitionTenantAccount.
 */
abstract class TenantStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $tenantAccountId,
        public readonly string $organizationId,
        public readonly ?string $tenantOrganizationId,
        public readonly ?string $from,
        public readonly string $to,
        public readonly ?string $reason,
        public readonly string $actorType,
    ) {}
}
