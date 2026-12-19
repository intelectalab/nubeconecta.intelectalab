<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Una métrica del inquilino llegó (o superó) `tenancy.usage.warning_percent` de su
 * límite efectivo (RN-TEN-011). Lo despacha ComputeTenantUsage una sola vez por cruce.
 */
final class TenantUsageWarning
{
    use Dispatchable;

    public function __construct(
        public readonly string $tenantAccountId,
        public readonly string $tenantOrganizationId,
        public readonly string $metric,
        public readonly int $used,
        public readonly int $limit,
        public readonly int $percent,
        public readonly bool $overLimit,
    ) {}
}
