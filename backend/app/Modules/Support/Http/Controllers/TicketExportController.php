<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Automation\Contracts\ExportRequester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** POST /admin/tickets/exports: el listado de tickets en cola (reporte `tickets`). */
final class TicketExportController
{
    public function __invoke(Request $request, ExportRequester $exports): JsonResponse
    {
        $data = $request->validate([
            'filters' => ['sometimes', 'nullable', 'array'],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'pdf'])],
        ]);

        return $exports->request($request, 'tickets', $data['filters'] ?? [], $data['format'])
            ->response()->setStatusCode(202);
    }
}
