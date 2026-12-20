<?php

declare(strict_types=1);

namespace App\Modules\Automation\Actions;

use App\Shared\Http\Problem\ProblemException;

/** Transición de estado no permitida por docs/03 §35 (422 `invalid_external_migration_transition`). */
final class InvalidExternalMigrationTransition extends ProblemException
{
    public static function between(?string $from, string $to): self
    {
        return new self(422, 'invalid_external_migration_transition', "No se puede pasar la migración de «{$from}» a «{$to}».");
    }
}
