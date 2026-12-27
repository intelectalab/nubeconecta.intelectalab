<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Domains\Models\Domain;
use App\Modules\Sales\Models\Lead;
use App\Modules\Services\Models\Service;
use App\Modules\Support\Models\Complaint;
use App\Modules\Support\Models\Ticket;
use App\Shared\Contracts\AccessControl;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/admin/kpis
 *
 * Valores REALES de un subconjunto conservador de indicadores del Panel de
 * indicadores, indexados por el id del KPI del front (data/kpi.ts). Solo se
 * incluyen los que tienen un cálculo claro; el resto sigue ilustrativo en la SPA.
 *
 * - Indicadores de flujo: mes calendario en curso (UTC). Indicadores de stock: hoy.
 * - Sin filtros por marca/categoría/responsable: siempre toda la organización
 *   (los modelos traen el scope global de organización).
 * - Montos en soles (unidad mayor). Si hay importes en otra moneda, el indicador
 *   monetario se OMITE (no hay conversión defendible): nunca se suman monedas.
 * - Cada clave solo aparece si el usuario tiene el permiso de su fuente.
 */
final class KpiController extends Controller
{
    /**
     * Indicadores que se sirven desde kpi_snapshots (DSH): el job ComputeKpiSnapshots los calcula
     * por organización y los persiste. Mapa [id del front => [código kpi_definitions, permiso de la fuente]].
     *
     * Son DISJUNTOS de los que se calculan en vivo más arriba (no se pisan). Solo valores totales
     * (sin desglose por marca/responsable), periodo vigente. Los montos salen de value_minor en PEN;
     * si el indicador tiene saldo en otra moneda se OMITE (no se mezclan monedas).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const SNAPSHOT_KPIS = [
        // Comercial
        'nuevos' => ['KPI-COM-05', 'services.service.view'],
        'perdidos' => ['KPI-COM-06', 'services.service.view'],
        'churn' => ['KPI-COM-07', 'services.service.view'],
        'arpu' => ['KPI-COM-08', 'services.service.view'],
        'ltv' => ['KPI-COM-09', 'services.service.view'],
        'enlinea' => ['KPI-COM-12', 'orders.order.view'],
        // CRM
        'conv' => ['KPI-CRM-03', 'sales.lead.view'],
        'ciclo' => ['KPI-CRM-06', 'sales.lead.view'],
        'sinseg' => ['KPI-CRM-07', 'sales.lead.view'],
        // Finanzas
        'reconocido' => ['KPI-FIN-03', 'billing.invoice.view'],
        'dso' => ['KPI-FIN-04', 'billing.invoice.view'],
        'costos' => ['KPI-FIN-10', 'finance.cost.view'],
        'refact' => ['KPI-FIN-11', 'finance.cost.view'],
        'comis' => ['KPI-FIN-13', 'billing.payment.view'],
        'recargos' => ['KPI-FIN-14', 'billing.invoice.view'],
        // Cobranza
        'compcump' => ['KPI-COB-05', 'billing.invoice.view'],
        'compinc' => ['KPI-COB-06', 'billing.invoice.view'],
        'susp' => ['KPI-COB-07', 'services.service.view'],
        'react' => ['KPI-COB-08', 'services.service.view'],
        // Operación
        'renov' => ['KPI-OPE-02', 'services.service.view'],
        'migra' => ['KPI-OPE-10', 'services.service.view'],
        'bkok' => ['KPI-OPE-06', 'monitoring.backup_run.view'],
        'uptime' => ['KPI-OPE-07', 'monitoring.monitor.view'],
        'inc' => ['KPI-OPE-08', 'monitoring.incident.view'],
        // Soporte
        'fr' => ['KPI-SOP-02', 'helpdesk.ticket.view'],
        'sol' => ['KPI-SOP-03', 'helpdesk.ticket.view'],
        'sla' => ['KPI-SOP-04', 'helpdesk.ticket.view'],
        'csat' => ['KPI-SOP-05', 'helpdesk.ticket.view'],
        'carga' => ['KPI-SOP-07', 'helpdesk.ticket.view'],
        // Reclamos
        'rplazo' => ['KPI-REC-03', 'complaints.complaint.view'],
        'rvenc' => ['KPI-REC-04', 'complaints.complaint.view'],
        'rtiempo' => ['KPI-REC-06', 'complaints.complaint.view'],
        // Web
        'ped' => ['KPI-WEB-01', 'orders.order.view'],
        'carr' => ['KPI-WEB-02', 'orders.order.view'],
        'convw' => ['KPI-WEB-04', 'orders.order.view'],
        'whois' => ['KPI-WEB-05', 'domains.domain.view'],
        'regs' => ['KPI-WEB-06', 'domains.domain.view'],
    ];

    public function __invoke(Request $request, AccessControl $access, DashboardController $dashboard, CurrentOrganization $org): JsonResponse
    {
        $user = $request->user();
        if ($access->mustChangePassword($user)) {
            throw new ProblemException(403, 'password_change_required');
        }
        if ($access->mustEnrollMfa($user)) {
            throw ProblemException::mfaRequired();
        }

        $now = now()->utc();
        $today = $now->toDateString();
        $from = $now->copy()->startOfMonth();
        $to = $now->copy()->endOfMonth();
        $asOf = $now->toIso8601String();
        $data = [];
        $put = function (string $id, int|float|null $value) use (&$data, $asOf): void {
            if ($value !== null) {
                $data[$id] = ['value' => $value, 'as_of' => $asOf];
            }
        };

        if ($access->allows($user, 'billing.invoice.view')) {
            // Facturado: comprobantes emitidos del mes (sin notas de crédito, borradores ni anulados).
            $put('facturado', $this->penMajor($this->sumByCurrency(
                Invoice::query()->whereIn('type', ['invoice', 'receipt', 'debit_note'])
                    ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overdue'])
                    ->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()]),
                'total_minor',
            )));

            // Cobranza: mismo universo que el aging de Inicio (saldo abierto con importe pendiente).
            $open = fn () => Invoice::query()->whereIn('status', PaymentService::OPEN_STATUSES)->where('balance_minor', '>', 0)->whereNotNull('due_date');
            $put('vencido', $this->penMajor($this->sumByCurrency($open()->where('due_date', '<', $today), 'balance_minor')));
            $put('porvencer', $this->penMajor($this->sumByCurrency(
                $open()->whereBetween('due_date', [$today, $now->copy()->addDays(30)->toDateString()]),
                'balance_minor',
            )));

            // MRR y ARR (ARR = MRR × 12): mismo cálculo que el panel de Inicio.
            $mrr = $dashboard->mrr(null);
            $foreign = array_filter($mrr, fn (array $r) => $r['currency'] !== 'PEN' && $r['amount_minor'] > 0);
            if ($foreign === []) {
                $pen = 0;
                foreach ($mrr as $r) {
                    $pen += $r['currency'] === 'PEN' ? $r['amount_minor'] : 0;
                }
                $put('mrr', $pen / 100);
                $put('arr', $pen * 12 / 100);
            }
        }

        if ($access->allows($user, 'billing.payment.view')) {
            // Cobrado: pagos validados cuya validación cae en el mes (los anulados quedan `rejected`).
            $validated = fn () => Payment::query()->where('status', 'validated')->whereBetween('validated_at', [$from, $to]);
            $put('cobrado', $this->penMajor($this->sumByCurrency($validated(), 'amount_minor')));
            // Vouchers validados: pagos por transferencia/depósito (no pasarela de tarjeta) validados en el mes.
            $put('vouch', $validated()->whereHas('method', fn ($q) => $q->where('kind', '!=', 'card_gateway'))->count());
        }

        if ($access->allows($user, 'sales.lead.view')) {
            $put('embudo', $this->penMajor($this->sumByCurrency(Lead::query()->where('status', 'open'), 'estimated_amount_minor')));
            $put('ganados', Lead::query()->where('status', 'won')->whereBetween('converted_at', [$from, $to])->count());
        }

        if ($access->allows($user, 'helpdesk.ticket.view')) {
            $put('tkab', Ticket::query()->whereNotIn('status', ['resolved', 'closed'])->count());
        }

        if ($access->allows($user, 'services.service.view')) {
            $put('activos', Service::query()->where('status', 'active')->whereNotNull('customer_id')->distinct()->count('customer_id'));
        }

        if ($access->allows($user, 'domains.domain.view')) {
            $put('domv', Domain::query()->where('status', 'active')
                ->whereBetween('registry_expires_at', [$today, $now->copy()->addDays(30)->toDateString()])->count());
        }

        if ($access->allows($user, 'complaints.complaint.view')) {
            $put('rrec', Complaint::query()->where('is_test', false)->whereBetween('received_at', [$from, $to])->count());
        }

        $this->mergeSnapshots($data, $access, $user, $org, $asOf);

        return response()->json(['data' => $data]);
    }

    /**
     * Rellena los indicadores servidos desde kpi_snapshots (DSH), sin pisar los calculados en vivo.
     * Aísla por organización de forma explícita (consulta cruda: no hay scope global) y respeta el
     * permiso de cada fuente. Montos en soles (unidad mayor); si hay saldo en otra moneda se omite.
     *
     * @param  array<string, array{value: int|float, as_of: string}>  $data
     */
    private function mergeSnapshots(array &$data, AccessControl $access, mixed $user, CurrentOrganization $org, string $asOf): void
    {
        $orgId = $org->idOrNull();
        if ($orgId === null) {
            return;
        }

        // Solo los códigos cuyo permiso tiene el usuario y cuyo id aún no vino del cálculo en vivo.
        $wanted = [];
        foreach (self::SNAPSHOT_KPIS as $id => [$code, $permission]) {
            if (! isset($data[$id]) && $access->allows($user, $permission)) {
                $wanted[$code] = $id;
            }
        }
        if ($wanted === []) {
            return;
        }

        // Fila total (sin desglose) del periodo más reciente de cada indicador, con aislamiento por organización.
        $rows = DB::select(
            'SELECT d.code AS code, d.unit AS unit, s.currency AS currency, s.value AS value, s.value_minor AS value_minor
               FROM kpi_snapshots s
               JOIN kpi_definitions d ON d.id = s.kpi_definition_id AND d.organization_id = s.organization_id
               JOIN (
                    SELECT kpi_definition_id, MAX(period_start) AS mp
                      FROM kpi_snapshots
                     WHERE organization_id = ? AND brand_id IS NULL AND owner_user_id IS NULL AND product_category_id IS NULL
                     GROUP BY kpi_definition_id
               ) m ON m.kpi_definition_id = s.kpi_definition_id AND m.mp = s.period_start
              WHERE s.organization_id = ?
                AND s.brand_id IS NULL AND s.owner_user_id IS NULL AND s.product_category_id IS NULL
                AND d.code = ANY(?)',
            [$orgId, $orgId, '{'.implode(',', array_keys($wanted)).'}'],
        );

        // Agrupa por código: un indicador monetario puede traer varias monedas (una fila por moneda).
        $byCode = [];
        foreach ($rows as $r) {
            $byCode[(string) $r->code][] = $r;
        }

        foreach ($byCode as $code => $group) {
            $id = $wanted[$code];
            $unit = (string) $group[0]->unit;
            if ($unit === 'money') {
                // No se mezclan monedas: si hay saldo en otra moneda, se omite el indicador.
                $foreign = false;
                $penMinor = 0;
                foreach ($group as $r) {
                    $minor = $r->value_minor === null ? 0 : (int) $r->value_minor;
                    if (trim((string) $r->currency) === 'PEN') {
                        $penMinor += $minor;
                    } elseif ($minor !== 0) {
                        $foreign = true;
                    }
                }
                if (! $foreign) {
                    $data[$id] = ['value' => $penMinor / 100, 'as_of' => $asOf];
                }

                continue;
            }

            // Indicadores no monetarios: una sola fila (sin moneda); se toma el valor tal cual.
            $value = $group[0]->value;
            if ($value !== null) {
                $data[$id] = ['value' => (float) $value, 'as_of' => $asOf];
            }
        }
    }

    /**
     * Suma por moneda (céntimos).
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @return array<string, int>
     */
    private function sumByCurrency(Builder $query, string $column): array
    {
        $out = [];
        foreach ($query->selectRaw("currency, SUM({$column}) as total")->groupBy('currency')->get() as $row) {
            $out[trim((string) $row->currency)] = (int) $row->total;
        }

        return $out;
    }

    /**
     * Soles (unidad mayor), 0 si no hay filas, o null si hay importes en otra
     * moneda (o sin moneda): no se mezclan monedas.
     *
     * @param  array<string, int>  $byCurrency
     */
    private function penMajor(array $byCurrency): ?float
    {
        foreach ($byCurrency as $currency => $total) {
            if ($currency !== 'PEN' && $total !== 0) {
                return null;
            }
        }

        return ($byCurrency['PEN'] ?? 0) / 100;
    }
}
