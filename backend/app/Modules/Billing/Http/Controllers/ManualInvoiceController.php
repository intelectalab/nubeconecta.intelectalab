<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Services\ManualInvoiceService;
use App\Shared\Contracts\AccessControl;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/admin/invoices (billing.invoice.create): factura o boleta manual.
 * Con `issue=true` exige además `billing.invoice.issue`. Importes en céntimos.
 */
final class ManualInvoiceController
{
    public function __construct(private readonly ManualInvoiceService $manual) {}

    public function store(Request $request, AccessControl $access, CurrentOrganization $org): JsonResponse
    {
        $orgId = $org->id();
        $data = $request->validate([
            'customer_id' => ['required', 'uuid', Rule::exists('customers', 'id')->where('organization_id', $orgId)],
            'brand_id' => ['required', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $orgId)],
            'type' => ['required', Rule::in(['invoice', 'receipt'])],
            'currency' => ['required', Rule::in(['PEN', 'USD'])],
            'tax_treatment' => ['required', Rule::in(['taxed', 'export'])],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'issue' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'min:1', 'max:500'],
            'items.*.quantity' => ['sometimes', 'numeric', 'gt:0', 'max:999999'],
            'items.*.unit_price_minor' => ['required', 'integer', 'min:1', 'max:9000000000'],
        ]);
        $issue = (bool) ($data['issue'] ?? false);
        if ($issue && ! $access->allows($request->user(), 'billing.invoice.issue')) {
            throw new ProblemException(403, 'forbidden', 'Falta el permiso para emitir comprobantes (billing.invoice.issue).');
        }
        $invoice = $this->manual->create($data, $issue);

        return (new InvoiceResource($invoice->load(['items', 'customer'])))->response()->setStatusCode(201);
    }
}
