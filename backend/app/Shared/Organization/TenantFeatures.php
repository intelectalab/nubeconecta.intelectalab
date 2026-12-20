<?php

declare(strict_types=1);

namespace App\Shared\Organization;

use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Funciones efectivas de una organización (W3 / RN-TEN-013 y RN-TEN-022).
 *
 * Las funciones de `saas_plans.features` solo están disponibles para el inquilino
 * cuyo plan las incluye o que tiene un complemento activo que las concede
 * (`saas_addons.kind = 'feature'`). Sin la función, la API responde 403
 * `feature_not_in_plan` y el panel la oculta. La organización operadora tiene todas.
 *
 * Decidido por tablas (no por modelos) para no acoplar Shared a los módulos, igual
 * que [[PlanLimits]].
 */
final class TenantFeatures
{
    /**
     * Funciones del catálogo que YA tienen implementación y, por tanto, se pueden
     * asignar a un plan o conceder como complemento (RN-TEN-013). El operador no debe
     * poder vender una función que no hace nada (CLAUDE.md regla 12).
     */
    public const AVAILABLE = [
        'wordpress_connector', 'site_templates', 'service_map', 'vault',
        'kpi_dashboard', 'priority_support', 'custom_portal_domain', 'custom_projects',
        'api_access',
    ];

    /**
     * Reservadas en el contrato (docs/01 §520) pero SIN implementación todavía: no se
     * pueden asignar ni conceder hasta que exista su módulo (AIA el asistente, y los
     * webhooks salientes). Siguen en el catálogo para no perder el código.
     */
    public const UNAVAILABLE = ['ai_assistant', 'outbound_webhooks'];

    /** Catálogo completo de funciones gateables (docs/01 §520). La operadora las tiene todas. */
    public const ALL = [...self::AVAILABLE, ...self::UNAVAILABLE];

    public function __construct(private readonly CurrentOrganization $current) {}

    /**
     * Funciones efectivas de la organización: operadora → todas; inquilino → las de
     * su plan más las de sus complementos de función activos.
     *
     * @return list<string>
     */
    public function effective(string $orgId): array
    {
        $org = DB::table('organizations as o')
            ->leftJoin('tenant_accounts as ta', 'ta.tenant_organization_id', '=', 'o.id')
            ->leftJoin('saas_plans as p', 'p.id', '=', DB::raw('coalesce(ta.saas_plan_id, o.saas_plan_id)'))
            ->where('o.id', $orgId)
            ->first(['o.is_operator', 'o.kind', 'ta.id as tenant_account_id', 'p.features']);

        if ($org === null || $org->is_operator || $org->kind === 'operator') {
            return self::ALL;
        }

        $planFeatures = [];
        if ($org->features !== null) {
            $decoded = json_decode((string) $org->features, true);
            $planFeatures = is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
        }

        $addonFeatures = [];
        if ($org->tenant_account_id !== null) {
            $addonFeatures = DB::table('tenant_addons as ta')
                ->join('saas_addons as sa', 'sa.id', '=', 'ta.saas_addon_id')
                ->where('ta.tenant_account_id', $org->tenant_account_id)
                ->where('ta.status', 'active')
                ->where(fn ($q) => $q->whereNull('ta.ends_at')->orWhere('ta.ends_at', '>', now()))
                ->where('sa.kind', 'feature')
                ->whereNotNull('sa.feature_code')
                ->pluck('sa.feature_code')
                ->all();
        }

        return array_values(array_unique(array_merge($planFeatures, $addonFeatures)));
    }

    /** ¿La organización tiene la función habilitada? */
    public function has(string $orgId, string $feature): bool
    {
        return in_array($feature, $this->effective($orgId), true);
    }

    /**
     * Lanza 403 `feature_not_in_plan` si la organización de la sesión no tiene la
     * función. La operadora siempre pasa.
     */
    public function assertHas(string $feature, ?string $orgId = null): void
    {
        $orgId ??= $this->current->id();
        if ($orgId === null || $this->has($orgId, $feature)) {
            return;
        }

        throw new ProblemException(
            403,
            'feature_not_in_plan',
            'Tu plan no incluye esta función. Contáctanos para habilitarla.',
            ['feature' => $feature],
        );
    }
}
