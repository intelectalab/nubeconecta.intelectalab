<?php

declare(strict_types=1);

namespace App\Modules\Automation\Jobs;

use RuntimeException;

/** El reporte supera `automation.export.max_rows`; su mensaje sí se muestra al usuario. */
final class ExportLimitExceeded extends RuntimeException {}
