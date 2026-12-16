<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Services\BillingAlignmentService;
use App\Modules\Customers\Models\Customer;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Alineación a la fecha única de facturación (RN-BIL-067):
 * - POST /admin/customers/{id}/billing-alignment/preview (billing.invoice.view): simula.
 * - POST /admin/customers/{id}/billing-alignment (billing.invoice.create, idempotente): aplica y emite.
 * Solo para clientes en modo unified_date; si no, 422.
 */
final class BillingAlignmentController
{
    public function __construct(private readonly BillingAlignmentService $alignment) {}

    public function preview(Request $request, string $id): JsonResponse
    {
        $customer = $this->unifiedCustomer($id);

        return response()->json(['data' => $this->alignment->preview($customer, $this->serviceIds($request))]);
    }

    public function align(Request $request, string $id): JsonResponse
    {
        $customer = $this->unifiedCustomer($id);

        return response()->json(['data' => $this->alignment->align($customer, $this->serviceIds($request))], 201);
    }

    private function unifiedCustomer(string $id): Customer
    {
        $customer = Customer::query()->whereNull('deleted_at')->findOrFail($id);
        if ($customer->invoice_consolidation !== 'unified_date') {
            throw ProblemException::validation(['invoice_consolidation' => ['El cliente no está en modo de fecha única (unified_date).']]);
        }

        return $customer;
    }

    /** @return list<string>|null */
    private function serviceIds(Request $request): ?array
    {
        $data = $request->validate([
            'service_ids' => ['sometimes', 'array'],
            'service_ids.*' => ['uuid'],
        ]);
        $ids = array_values(array_filter((array) ($data['service_ids'] ?? []), 'is_string'));

        return $ids === [] ? null : $ids;
    }
}
