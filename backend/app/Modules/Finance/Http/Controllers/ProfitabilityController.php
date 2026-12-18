<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Models\CostAllocation;
use App\Modules\Services\Support\Cycle;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rentabilidad por mes: costo asignado frente a ingreso recurrente, por servicio
 * (por defecto) o por cliente (`dimension=customer`, P-FIN-03).
 *
 * - Costo: suma de cost_allocations del periodo, por dimensión y moneda.
 * - Ingreso: suscripciones activas en el mes (por fechas starts_on/ends_on),
 *   precio normalizado a mensual (price_minor*quantity / meses del ciclo),
 *   por dimensión y moneda. Misma base que el MRR del tablero.
 * - Margen: ingreso − costo, SOLO cuando ambos están en la misma moneda
 *   (no se inventa tipo de cambio). Una fila por combinación dimensión+moneda.
 *   Por cliente, los costos se atribuyen al cliente del servicio al que se asignaron.
 */
final class ProfitabilityController
{
    public function __construct(private readonly CurrentOrganization $organization) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'period_month' => ['required', 'date_format:Y-m-d'],
            'dimension' => ['sometimes', 'in:service,customer'],
        ]);
        abort_unless(substr($data['period_month'], 8, 2) === '01', 422);
        $byCustomer = ($data['dimension'] ?? 'service') === 'customer';
        $idKey = $byCustomer ? 'customer_id' : 'service_id';
        $nameKey = $byCustomer ? 'customer_name' : 'service_name';
        $org = $this->organization->id();
        $monthStart = Carbon::parse($data['period_month'])->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth();
        // Nombre a mostrar del cliente: razón social, o nombre comercial si existe.
        $customerName = "COALESCE(NULLIF(customers.trade_name, ''), customers.legal_name)";

        // --- Costo asignado por dimensión y moneda ---
        $costQuery = CostAllocation::query()->where('cost_allocations.organization_id', $org)
            ->join('costs', function ($join) use ($org): void { $join->on('costs.id', '=', 'cost_allocations.cost_id')->where('costs.organization_id', '=', $org); })
            ->join('services', function ($join) use ($org): void { $join->on('services.id', '=', 'cost_allocations.service_id')->where('services.organization_id', '=', $org); })
            ->whereDate('costs.period_month', $data['period_month']);
        if ($byCustomer) {
            $costRows = $costQuery
                ->join('customers', function ($join) use ($org): void { $join->on('customers.id', '=', 'services.customer_id')->where('customers.organization_id', '=', $org); })
                ->select('services.customer_id as dim_id', DB::raw("$customerName as dim_name"), 'cost_allocations.cost_currency as currency', DB::raw('SUM(cost_allocations.amount_minor) as cost_minor'))
                ->groupBy('services.customer_id', DB::raw($customerName), 'cost_allocations.cost_currency')->get();
        } else {
            $costRows = $costQuery
                ->select('cost_allocations.service_id as dim_id', 'services.label as dim_name', 'cost_allocations.cost_currency as currency', DB::raw('SUM(cost_allocations.amount_minor) as cost_minor'))
                ->groupBy('cost_allocations.service_id', 'services.label', 'cost_allocations.cost_currency')->get();
        }

        // --- Ingreso recurrente mensualizado por dimensión y moneda ---
        $subQuery = DB::table('subscriptions')->where('subscriptions.organization_id', $org)
            ->join('services', function ($join) use ($org): void { $join->on('services.id', '=', 'subscriptions.service_id')->where('services.organization_id', '=', $org); })
            ->whereIn('subscriptions.cycle', array_keys(Cycle::MONTHS))
            ->whereDate('subscriptions.starts_on', '<=', $monthEnd->toDateString())
            ->where(fn ($q) => $q->whereNull('subscriptions.ends_on')->orWhereDate('subscriptions.ends_on', '>=', $monthStart->toDateString()));
        if ($byCustomer) {
            $subs = $subQuery
                ->join('customers', function ($join) use ($org): void { $join->on('customers.id', '=', 'services.customer_id')->where('customers.organization_id', '=', $org); })
                ->get([DB::raw('services.customer_id as dim_id'), DB::raw("$customerName as dim_name"), 'subscriptions.currency', 'subscriptions.cycle', 'subscriptions.price_minor', 'subscriptions.quantity']);
        } else {
            $subs = $subQuery
                ->get(['subscriptions.service_id as dim_id', 'services.label as dim_name', 'subscriptions.currency', 'subscriptions.cycle', 'subscriptions.price_minor', 'subscriptions.quantity']);
        }

        // Acumular por clave dimensión|moneda.
        $acc = [];
        $name = [];
        $key = static fn (string $id, string $cur): string => $id.'|'.$cur;
        foreach ($costRows as $r) {
            $k = $key($r->dim_id, $r->currency);
            $acc[$k] ??= ['dim_id' => $r->dim_id, 'currency' => $r->currency, 'revenue_minor' => 0, 'allocated_cost_minor' => 0];
            $acc[$k]['allocated_cost_minor'] += (int) $r->cost_minor;
            $name[$r->dim_id] = $r->dim_name;
        }
        foreach ($subs as $s) {
            $k = $key($s->dim_id, $s->currency);
            $acc[$k] ??= ['dim_id' => $s->dim_id, 'currency' => $s->currency, 'revenue_minor' => 0, 'allocated_cost_minor' => 0];
            $acc[$k]['revenue_minor'] += (int) round(((float) $s->price_minor * (float) $s->quantity) / Cycle::MONTHS[$s->cycle]);
            $name[$s->dim_id] = $s->dim_name;
        }

        $rows = [];
        foreach ($acc as $row) {
            $margin = $row['revenue_minor'] - $row['allocated_cost_minor'];
            $rows[] = [
                $idKey => $row['dim_id'],
                $nameKey => $name[$row['dim_id']] ?? null,
                'currency' => $row['currency'],
                'revenue_minor' => $row['revenue_minor'],
                'allocated_cost_minor' => $row['allocated_cost_minor'],
                'margin_minor' => $margin,
                'margin_pct' => $row['revenue_minor'] > 0 ? round($margin / $row['revenue_minor'] * 100, 1) : null,
            ];
        }
        usort($rows, static fn ($a, $b) => [strtolower((string) $a[$nameKey]), $a['currency']] <=> [strtolower((string) $b[$nameKey]), $b['currency']]);

        $totals = [];
        foreach ($rows as $row) {
            $cur = $row['currency'];
            $totals[$cur] ??= ['currency' => $cur, 'revenue_minor' => 0, 'allocated_cost_minor' => 0];
            $totals[$cur]['revenue_minor'] += $row['revenue_minor'];
            $totals[$cur]['allocated_cost_minor'] += $row['allocated_cost_minor'];
        }
        $totals = array_map(static function (array $t): array {
            $t['margin_minor'] = $t['revenue_minor'] - $t['allocated_cost_minor'];
            $t['margin_pct'] = $t['revenue_minor'] > 0 ? round($t['margin_minor'] / $t['revenue_minor'] * 100, 1) : null;

            return $t;
        }, array_values($totals));

        return response()->json(['data' => $rows, 'totals' => $totals]);
    }
}
