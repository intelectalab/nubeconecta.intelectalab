<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Models\EInvoiceSubmission;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\StoredFile;
use App\Modules\Billing\Services\EInvoiceService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /admin/einvoice-submissions (P-BIL-04): intentos de envío a SUNAT, reenvío y archivos fiscales. */
final class EInvoiceSubmissionController
{
    public function __construct(private readonly EInvoiceService $einvoices) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.invoice_id' => ['sometimes', 'uuid'], 'filter.provider' => ['sometimes', 'string', 'max:60'],
            'filter.status' => ['sometimes', Rule::in(EInvoiceSubmission::STATUSES)], 'filter.operation' => ['sometimes', Rule::in(EInvoiceSubmission::OPERATIONS)],
        ]);
        $query = EInvoiceSubmission::query();
        foreach (['invoice_id', 'provider', 'status', 'operation'] as $column) {
            if (is_string($value = $request->input("filter.{$column}")) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return CursorPagination::respond($query, $request, ['created_at', 'sent_at'], JsonResource::class);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => EInvoiceSubmission::query()->findOrFail($id)]);
    }

    public function retry(string $id): JsonResponse
    {
        $submission = EInvoiceSubmission::query()->findOrFail($id);
        $this->einvoices->retry(Invoice::query()->findOrFail($submission->invoice_id));

        return response()->json(['data' => $submission->refresh()], 202);
    }

    public function retryInvoice(string $id): JsonResponse
    {
        $invoice = Invoice::query()->findOrFail($id);
        $this->einvoices->retry($invoice);

        return response()->json(['data' => ['invoice_id' => $invoice->id, 'fiscal_status' => $invoice->refresh()->fiscal_status]], 202);
    }

    public function file(string $id, string $kind): StreamedResponse
    {
        $invoice = Invoice::query()->findOrFail($id);
        $fileId = EInvoiceSubmission::query()->where('invoice_id', $invoice->id)->whereNotNull($kind.'_file_id')->orderByDesc('created_at')->value($kind.'_file_id');
        $file = $fileId === null ? null : StoredFile::query()->find($fileId);
        if ($file === null || ! Storage::disk($file->disk)->exists($file->path)) {
            throw new ProblemException(404, 'not_found', 'Este archivo todavía no está disponible.');
        }

        return Storage::disk($file->disk)->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
