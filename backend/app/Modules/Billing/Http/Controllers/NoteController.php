<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\NoteService;
use App\Modules\Billing\Support\NoteReasons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/admin/invoices/{id}/credit-notes y /debit-notes (billing.invoice.create).
 * Importes en céntimos (`unit_price_minor`); la moneda y el IGV son los del comprobante corregido.
 */
final class NoteController
{
    public function __construct(private readonly NoteService $notes) {}

    public function credit(Request $request, string $id): JsonResponse
    {
        return $this->store($request, $id, 'credit_note');
    }

    public function debit(Request $request, string $id): JsonResponse
    {
        return $this->store($request, $id, 'debit_note');
    }

    private function store(Request $request, string $id, string $type): JsonResponse
    {
        $data = $request->validate([
            'reason_code' => ['required', 'string', Rule::in(array_keys(NoteReasons::for($type)))],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'items' => ['sometimes', 'array', 'max:100'],
            'items.*.description' => ['required', 'string', 'min:1', 'max:500'],
            'items.*.quantity' => ['sometimes', 'numeric', 'gt:0', 'max:999999'],
            'items.*.unit_price_minor' => ['required', 'integer', 'min:1', 'max:9000000000'],
        ]);
        $note = $this->notes->create($type, Invoice::query()->findOrFail($id)->id, $data);

        return (new InvoiceResource($note->load(['items', 'customer'])))->response()->setStatusCode(201);
    }
}
