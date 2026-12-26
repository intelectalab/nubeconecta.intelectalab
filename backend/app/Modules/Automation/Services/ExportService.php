<?php

declare(strict_types=1);

namespace App\Modules\Automation\Services;

use App\Modules\Automation\Contracts\ExportRequester;
use App\Modules\Automation\Http\Resources\ExportResource;
use App\Modules\Automation\Jobs\RunExport;
use App\Modules\Automation\Models\Export;
use App\Shared\Audit\AuditLogger;
use App\Shared\Authorization\PermissionGate;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExportService implements ExportRequester
{
    public function __construct(
        private readonly ReportExporterRegistry $registry,
        private readonly PermissionGate $gate,
        private readonly AuditLogger $audit,
    ) {}

    public function request(Request $request, string $report, array $filters, string $format): ExportResource
    {
        $exporter = $this->registry->find($report)
            ?? throw ProblemException::validation(['report' => ['Este reporte todavía no se puede exportar.']]);
        $this->gate->check($request, $exporter->permission());

        if ($format !== 'csv') {
            throw ProblemException::validation(['format' => ['Por ahora solo se puede exportar en CSV.']]);
        }
        $filters = $exporter->validateFilters($filters);

        $export = DB::transaction(function () use ($report, $filters, $format): Export {
            $export = Export::query()->create(['report' => $report, 'filters' => $filters, 'format' => $format]);
            $this->audit->record('export.created', 'export', $export->id, null, $export->attributesToArray());

            return $export;
        });

        RunExport::dispatch((string) $export->id);

        return new ExportResource($export);
    }
}
