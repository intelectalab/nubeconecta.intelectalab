<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Foundation\Events\Dispatchable;

/** El dominio propio del inquilino quedó verificado (TXT+CNAME) y con certificado: ya sirve el panel o el portal (M-TEN, máquina 34). */
final class TenantDomainActivated
{
    use Dispatchable;

    public function __construct(public readonly TenantDomain $domain) {}
}
