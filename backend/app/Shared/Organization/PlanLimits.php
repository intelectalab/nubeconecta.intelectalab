<?php

declare(strict_types=1);

namespace App\Shared\Organization;

use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Límites del plan SaaS por inquilino (multitenancy Fase 3). Cuenta el uso real
 * y lo compara con el tope del plan de la organización antes de crear recursos.
 *
 * Decidido por tablas (no por modelos) para no acoplar Shared a los módulos.
 * `NULL` en un límite = ilimitado. La organización operadora (o sin plan) no
 * tiene topes. Métricas: `staff_users`, `customers`, `services`, `brands`.
 */
final class PlanLimits
{
    public const METRICS = ['staff_users', 'customers', 'services', 'brands'];

    /** Etiqueta en español por métrica, para el mensaje de error. */
    private const LABEL = ['staff_users' => 'usuarios internos', 'customers' => 'clientes', 'services' => 'servicios', 'brands' => 'marcas'];

    /** Complemento SaaS → métrica que amplía (RN-TEN-011: el límite efectivo es plan + complementos). */
    private const ADDON_METRIC = ['extra_customers_block' => 'customers', 'extra_brand' => 'brands', 'extra_staff_user' => 'staff_users'];

    public function __construct(
        private readonly CurrentOrganization $current,
        private readonly SettingsReader $settings,
    ) {}

    /**
     * Uso actual del inquilino por métrica.
     *
     * @return array{staff_users:int, customers:int, services:int, brands:int}
     */
    public function usage(string $orgId): array
    {
        return [
            'staff_users' => (int) DB::table('users')->where('organization_id', $orgId)->where('type', 'staff')->whereNull('deleted_at')->count(),
            'customers' => (int) DB::table('customers')->where('organization_id', $orgId)->where('status', 'active')->whereNull('deleted_at')->count(),
            'services' => (int) DB::table('services')->where('organization_id', $orgId)->whereNull('deleted_at')->count(),
            'brands' => (int) DB::table('brands')->where('organization_id', $orgId)->whereNull('deleted_at')->count(),
        ];
    }

    /**
     * Topes del plan del inquilino (NULL = ilimitado). Operadora o sin plan → todo NULL.
     *
     * @return array{staff_users:?int, customers:?int, services:?int, brands:?int}
     */
    public function limits(string $orgId): array
    {
        // Fuente de verdad W0: el plan de la cuenta canónica (tenant_accounts); si el
        // inquilino aún no tiene cuenta, el espejo saas_plan_id de organizations.
        $row = DB::table('organizations as o')
            ->leftJoin('tenant_accounts as ta', 'ta.tenant_organization_id', '=', 'o.id')
            ->leftJoin('saas_plans as p', 'p.id', '=', DB::raw('coalesce(ta.saas_plan_id, o.saas_plan_id)'))
            ->where('o.id', $orgId)
            ->first(['o.is_operator', 'p.max_staff_users', 'p.max_customers', 'p.max_services', 'p.max_brands']);

        if ($row === null || $row->is_operator) {
            return ['staff_users' => null, 'customers' => null, 'services' => null, 'brands' => null];
        }

        return $this->withAddons($orgId, [
            'staff_users' => $row->max_staff_users === null ? null : (int) $row->max_staff_users,
            'customers' => $row->max_customers === null ? null : (int) $row->max_customers,
            'services' => $row->max_services === null ? null : (int) $row->max_services,
            'brands' => $row->max_brands === null ? null : (int) $row->max_brands,
        ]);
    }

    /**
     * Topes de un plan concreto (más los complementos vigentes del inquilino): sirve
     * para evaluar un cambio de plan antes de aplicarlo.
     *
     * @return array{staff_users:?int, customers:?int, services:?int, brands:?int}
     */
    public function limitsForPlan(string $orgId, string $planId): array
    {
        $p = DB::table('saas_plans')->where('id', $planId)->first(['max_staff_users', 'max_customers', 'max_services', 'max_brands']);
        if ($p === null) {
            return ['staff_users' => null, 'customers' => null, 'services' => null, 'brands' => null];
        }

        return $this->withAddons($orgId, [
            'staff_users' => $p->max_staff_users === null ? null : (int) $p->max_staff_users,
            'customers' => $p->max_customers === null ? null : (int) $p->max_customers,
            'services' => $p->max_services === null ? null : (int) $p->max_services,
            'brands' => $p->max_brands === null ? null : (int) $p->max_brands,
        ]);
    }

    /**
     * Suma al tope del plan los bloques de los complementos activos y vigentes
     * (`extra_customers_block`: unit_size × cantidad; `extra_brand` y `extra_staff_user`:
     * cantidad × unit_size, 1 si no lo define). Un tope NULL (ilimitado) no cambia.
     *
     * @param  array{staff_users:?int, customers:?int, services:?int, brands:?int}  $limits
     * @return array{staff_users:?int, customers:?int, services:?int, brands:?int}
     */
    private function withAddons(string $orgId, array $limits): array
    {
        $rows = Platform::crossOrg(fn () => DB::table('tenant_addons as t')
            ->join('tenant_accounts as a', 'a.id', '=', 't.tenant_account_id')
            ->join('saas_addons as s', 's.id', '=', 't.saas_addon_id')
            ->where('a.tenant_organization_id', $orgId)
            ->where('t.status', 'active')
            ->where(fn ($q) => $q->whereNull('t.ends_at')->orWhere('t.ends_at', '>', now()))
            ->whereIn('s.kind', array_keys(self::ADDON_METRIC))
            ->get(['s.kind', 's.unit_size', 't.quantity']));

        foreach ($rows as $r) {
            $metric = self::ADDON_METRIC[$r->kind];
            if ($limits[$metric] !== null) {
                $limits[$metric] += (int) $r->quantity * (int) ($r->unit_size ?? 1);
            }
        }

        return $limits;
    }

    /**
     * Estado del exceso del inquilino (RN-TEN-011). El inicio de la gracia es la racha
     * de instantáneas diarias `over_limit = true` consecutivas que termina en la última
     * instantánea (no hay columna propia). Sin racha → `over = false`.
     *
     * @return array{over:bool, since:?CarbonImmutable, grace_ends_at:?CarbonImmutable, in_grace:bool}
     */
    public function overLimitState(string $orgId): array
    {
        $none = ['over' => false, 'since' => null, 'grace_ends_at' => null, 'in_grace' => false];

        return Platform::crossOrg(function () use ($orgId, $none): array {
            $accountId = DB::table('tenant_accounts')->where('tenant_organization_id', $orgId)->value('id');
            if ($accountId === null) {
                return $none;
            }
            $snaps = DB::table('tenant_usage_snapshots')->where('tenant_account_id', $accountId);
            $latest = (clone $snaps)->orderByDesc('snapshot_date')->first(['snapshot_date', 'over_limit']);
            if ($latest === null || ! $latest->over_limit) {
                return $none;
            }
            $lastOk = (clone $snaps)->where('over_limit', false)->max('snapshot_date');
            $since = (clone $snaps)->where('over_limit', true)
                ->when($lastOk !== null, fn ($q) => $q->where('snapshot_date', '>', $lastOk))
                ->min('snapshot_date');
            $since = CarbonImmutable::parse((string) $since)->startOfDay();
            $graceDays = max(0, $this->platformGraceDays());
            $ends = $since->addDays($graceDays);

            return ['over' => true, 'since' => $since, 'grace_ends_at' => $ends, 'in_grace' => now()->lt($ends)];
        });
    }

    /** `tenancy.usage.over_limit_grace_days` es un ajuste de la plataforma: se lee en la operadora. */
    private function platformGraceDays(): int
    {
        $operatorId = DB::table('organizations')->where('is_operator', true)->value('id');

        return $this->current->runAs($operatorId === null ? null : (string) $operatorId,
            fn () => $this->settings->int('tenancy.usage.over_limit_grace_days', 7));
    }

    /**
     * Lanza 422 `plan_limit_reached` si crear `$incoming` recursos de `$metric`
     * superaría el tope del plan del inquilino. Sin plan/ilimitado → no hace nada.
     */
    public function assertCanAdd(string $metric, int $incoming = 1, ?string $orgId = null): void
    {
        $orgId ??= $this->current->id();
        $limit = $this->limits($orgId)[$metric] ?? null;
        if ($limit === null) {
            return;
        }
        $used = $this->usage($orgId)[$metric];
        if ($used + $incoming > $limit) {
            // RN-TEN-011: dentro del plazo de gracia de un exceso ya medido NO se bloquea;
            // sin exceso en curso (tope duro del plan) o vencida la gracia → 422.
            $state = $this->overLimitState($orgId);
            if ($state['over'] && $state['in_grace']) {
                return;
            }
            $label = self::LABEL[$metric] ?? $metric;
            throw new ProblemException(
                422,
                'plan_limit_reached',
                "El plan de este inquilino permite hasta {$limit} {$label} (en uso: {$used}). Actualiza el plan para agregar más.",
                ['metric' => $metric, 'limit' => $limit, 'used' => $used],
            );
        }
    }

    /**
     * Guard de cambio de plan: 422 `plan_limit_reached` si el tope del plan nuevo (más
     * los complementos) es menor que el consumo actual de alguna métrica. Nunca se
     * borran datos para que quepan (RN-TEN-011).
     */
    public function assertCanChangePlan(string $orgId, string $newPlanId): void
    {
        $limits = $this->limitsForPlan($orgId, $newPlanId);
        $usage = $this->usage($orgId);
        foreach (self::METRICS as $metric) {
            $limit = $limits[$metric];
            if ($limit !== null && $usage[$metric] > $limit) {
                $label = self::LABEL[$metric];
                throw new ProblemException(
                    422,
                    'plan_limit_reached',
                    "El plan nuevo permite hasta {$limit} {$label} y el inquilino usa {$usage[$metric]}. Reduce el uso o elige otro plan.",
                    ['metric' => $metric, 'limit' => $limit, 'used' => $usage[$metric]],
                );
            }
        }
    }
}
