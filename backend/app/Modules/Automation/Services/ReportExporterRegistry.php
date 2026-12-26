<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use App\Modules\Automation\Contracts\ReportExporter;

/** Generadores disponibles por `report`. Un reporte sin generador no se puede pedir. */
final class ReportExporterRegistry
{
    /** @var array<string, ReportExporter> */
    private array $exporters = [];

    /** @param iterable<ReportExporter> $exporters */
    public function __construct(iterable $exporters)
    {
        foreach ($exporters as $exporter) {
            $this->exporters[$exporter->report()] = $exporter;
        }
    }

    public function find(string $report): ?ReportExporter
    {
        return $this->exporters[$report] ?? null;
    }
}
