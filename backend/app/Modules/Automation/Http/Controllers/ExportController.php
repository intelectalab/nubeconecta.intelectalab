<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Contracts\ExportRequester;
use App\Modules\Automation\Http\Resources\ExportResource;
use App\Modules\Automation\Models\Export;
use App\Modules\Automation\Services\ReportExporterRegistry;
use App\Modules\Files\Models\File;
use App\Modules\Files\Services\FileService;
use App\Shared\Authorization\PermissionGate;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Exportaciones (P-AUT-08). Cada usuario ve solo las suyas (M-AUT §7), dentro de su organización. */
final class ExportController
{
    /** Vida máxima de cada enlace firmado; se emite uno nuevo en cada consulta. */
    private const LINK_MINUTES = 5;

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['sometimes', 'nullable', Rule::in(Export::STATUSES)],
            'filter.report' => ['sometimes', 'nullable', Rule::in(Export::REPORTS)],
        ]);
        $query = Export::query()->where('created_by', $request->user()->id)
            ->when($request->input('filter.report'), fn ($q, $report) => $q->where('report', $report));

        match ($request->input('filter.status')) {
            null => null,
            'expired' => $query->where(fn ($q) => $q->where('status', 'expired')
                ->orWhere(fn ($c) => $c->where('status', 'completed')->where('expires_at', '<=', now()))),
            'completed' => $query->where('status', 'completed')->where('expires_at', '>', now()),
            default => $query->where('status', $request->input('filter.status')),
        };

        return CursorPagination::respond($query, $request, ['created_at', 'updated_at'], ExportResource::class);
    }

    public function store(Request $request, ExportRequester $exports): JsonResponse
    {
        $data = $request->validate([
            'report' => ['required', Rule::in(Export::REPORTS)],
            'filters' => ['sometimes', 'nullable', 'array'],
            'format' => ['required', Rule::in(Export::FORMATS)],
        ]);

        return $exports->request($request, $data['report'], $data['filters'] ?? [], $data['format'])
            ->response()->setStatusCode(201);
    }

    public function show(
        Request $request,
        string $id,
        ReportExporterRegistry $registry,
        PermissionGate $gate,
        FileService $files,
    ): JsonResponse {
        $export = Export::query()->where('created_by', $request->user()->id)->findOrFail($id);
        $data = (new ExportResource($export))->resolve($request);

        if ($export->status === 'completed' && ! $export->isExpired()) {
            // Si el usuario perdió el permiso de la entidad, ya no puede descargarla.
            if (($exporter = $registry->find($export->report)) !== null) {
                $gate->check($request, $exporter->permission());
            }
            $minutes = max(1, min(self::LINK_MINUTES, (int) now()->diffInMinutes($export->expires_at)));
            $data['temporary_url'] = $files->temporaryUrl(File::query()->findOrFail($export->file_id), $minutes);
        }

        return response()->json(['data' => $data]);
    }
}
