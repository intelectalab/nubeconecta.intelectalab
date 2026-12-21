<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services\Readers;

use App\Modules\Automation\Contracts\ExternalSourceReader;
use App\Modules\Automation\Models\ExternalMigration;
use App\Shared\Http\Problem\ProblemException;

/**
 * Elige el lector del origen de una migración. Nuevos orígenes (WHMCS, Blesta,
 * WHM, API a medida de AlojamientoPlus…) se registran aquí sin tocar el resto.
 */
final class ExternalSourceReaderFactory
{
    /** @param iterable<ExternalSourceReader> $readers */
    public function __construct(private readonly iterable $readers) {}

    public function for(ExternalMigration $migration): ExternalSourceReader
    {
        foreach ($this->readers as $reader) {
            if ($reader->supports($migration)) {
                return $reader;
            }
        }

        throw new ProblemException(
            422,
            'external_migration_source_unsupported',
            "Todavía no hay lector para el origen «{$migration->source_system}» ({$migration->source_kind})."
        );
    }
}
