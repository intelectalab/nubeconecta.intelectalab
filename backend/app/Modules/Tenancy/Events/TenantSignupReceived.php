<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Registro de inquilino recibido desde la web comercial o ventas (M-TEN, F1). Tras el commit. */
final class TenantSignupReceived implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $signupId,
    ) {}
}
