<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Inquilino aprovisionado: organización, marca, admin, subdominio y cuenta trial (M-TEN, F1). */
final class TenantProvisioned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $tenantAccountId,
        public readonly string $tenantOrganizationId,
        public readonly ?string $signupId = null,
    ) {}
}
