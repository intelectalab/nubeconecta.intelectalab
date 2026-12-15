<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Resources\PaymentSettlementLineResource;
use App\Modules\Billing\Models\PaymentSettlementLine;
use App\Modules\Billing\Services\SettlementReconciliationService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Conciliación de la liquidación de la pasarela de pagos (P-BIL): importar el
 * reporte de settlement (CSV) y revisar qué cobros cuadran con los pagos, cuáles
 * difieren y cuáles no tienen pago. Permisos reutilizados: ver = billing.payment.view,
 * importar/conciliar = billing.payment.validate (que ya cubre «confirmar conciliaciones»).
 */
final class SettlementController
{
    public function __construct(private readonly CurrentOrganization $organization) {}

    public function index(Request $request): JsonResponse
    {
        $org = $this->organization->id();
        $query = PaymentSettlementLine::query()->where('organization_id', $org);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->query('transaction_type')) {
            $query->where('transaction_type', $type);
        }
        if ($method = $request->query('payment_method_id')) {
            $query->where('payment_method_id', $method);
        }
        if ($from = $request->query('from')) {
            $query->whereDate('settlement_date', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $query->whereDate('settlement_date', '<=', $to);
        }

        return CursorPagination::respond($query, $request, ['settlement_date', 'created_at', 'gross_minor'], PaymentSettlementLineResource::class);
    }

    /** Totales por estado + comisiones retenidas y neto abonado, para el panel de conciliación. */
    public function summary(Request $request): JsonResponse
    {
        $org = $this->organization->id();
        $base = PaymentSettlementLine::query()->where('organization_id', $org);
        if ($method = $request->query('payment_method_id')) {
            $base->where('payment_method_id', $method);
        }
        if ($from = $request->query('from')) {
            $base->whereDate('settlement_date', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $base->whereDate('settlement_date', '<=', $to);
        }

        $byStatus = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(['data' => [
            'lines' => (int) (clone $base)->count(),
            'matched' => (int) ($byStatus['matched'] ?? 0),
            'difference' => (int) ($byStatus['difference'] ?? 0),
            'unmatched' => (int) ($byStatus['unmatched'] ?? 0),
            'gross_minor' => (int) (clone $base)->sum('gross_minor'),
            'fee_minor' => (int) (clone $base)->sum('fee_minor'),
            'net_minor' => (int) (clone $base)->sum('net_minor'),
        ]]);
    }

    public function import(Request $request, SettlementReconciliationService $service): JsonResponse
    {
        $org = $this->organization->id();
        $data = $request->validate([
            'payment_method_id' => ['required', 'uuid', Rule::exists('payment_methods', 'id')->where('organization_id', $org)],
            'csv' => ['required_without:file', 'string'],
            'file' => ['required_without:csv', 'file', 'max:5120'],
        ]);

        $csv = $request->hasFile('file')
            ? (string) $request->file('file')->get()
            : (string) $data['csv'];

        if (trim($csv) === '') {
            throw new ProblemException(422, 'empty_csv', 'El archivo de liquidación está vacío.');
        }

        $summary = $service->importCsv($data['payment_method_id'], $csv);

        return response()->json(['data' => $summary]);
    }
}
