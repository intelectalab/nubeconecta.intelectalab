<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Shared\Http\Problem\ProblemException;

/** Transición de estado no permitida por docs/03 §32 (422 `invalid_tenant_transition`). */
final class InvalidTenantTransition extends ProblemException
{
    public static function between(?string $from, string $to): self
    {
        return new self(422, 'invalid_tenant_transition', "No se puede pasar la cuenta de «{$from}» a «{$to}».");
    }
}
