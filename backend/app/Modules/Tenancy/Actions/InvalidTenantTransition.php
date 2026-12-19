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

    /** docs/03 §32: `cancelled → closed` exige la exportación generada antes de cerrar. */
    public static function missingExport(): self
    {
        return new self(422, 'tenant_export_required', 'No se puede cerrar la cuenta sin la exportación de datos generada.');
    }
}
