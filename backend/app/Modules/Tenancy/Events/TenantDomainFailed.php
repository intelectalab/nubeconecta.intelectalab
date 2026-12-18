<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Foundation\Events\Dispatchable;

/** El dominio propio del inquilino no se verificó dentro del plazo (M-TEN, máquina 34); el motivo va en failure_reason. */
final class TenantDomainFailed
{
    use Dispatchable;

    public function __construct(public readonly TenantDomain $domain, public readonly string $reason) {}
}
