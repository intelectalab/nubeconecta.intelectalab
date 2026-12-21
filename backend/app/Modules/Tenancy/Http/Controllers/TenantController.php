<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Services\AdminInvitationService;
use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Http\Resources\TenantResource;
use App\Modules\Tenancy\Models\SaasAddon;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantAddon;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\PlanLimits;
use App\Shared\Organization\TenantFeatures;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gestión de inquilinos por el operador (multitenancy Fase 1). Las consultas
 * son cross-organización a propósito: `organizations` no lleva filtro por
 * organización (es la raíz). El acceso lo restringe el middleware `operator`
 * (solo la organización operadora) + el permiso `tenancy.*`.
 */
final class TenantController
{
    public function __construct(
        private readonly TenantProvisioner $provisioner,
        private readonly AuditLogger $audit,
        private readonly AdminInvitationService $invitations,
        private readonly TransitionTenantAccount $transition,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Uso por inquilino en una sola consulta (subconsultas correlacionadas, sin N+1).
        $query = Organization::query()->where('is_operator', false)->with(['saasPlan', 'tenantAccount.plan'])
            ->select('organizations.*')
            ->addSelect([
                'usage_staff' => DB::table('users')->selectRaw('count(*)')->whereColumn('users.organization_id', 'organizations.id')->where('type', 'staff')->whereNull('deleted_at'),
                'usage_customers' => DB::table('customers')->selectRaw('count(*)')->whereColumn('customers.organization_id', 'organizations.id')->whereNull('deleted_at'),
                'usage_services' => DB::table('services')->selectRaw('count(*)')->whereColumn('services.organization_id', 'organizations.id')->whereNull('deleted_at'),
            ]);

        return CursorPagination::respond($query, $request, ['created_at', 'name', 'slug', 'status'], TenantResource::class);
    }

    public function show(string $id): TenantResource
    {
        $org = Organization::query()->where('is_operator', false)->with(['saasPlan', 'tenantAccount.plan'])->findOrFail($id);
        $org->setAttribute('usage', app(PlanLimits::class)->usage($org->id));

        return new TenantResource($org);
    }

    /** Renueva la suscripción: nueva fecha de vencimiento y reactiva al inquilino. */
    public function renew(Request $request, string $id): TenantResource
    {
        $data = $request->validate(['saas_renewal_date' => ['required', 'date', 'after:today']]);
        $org = $this->tenant($id);
        $org->forceFill(['saas_renewal_date' => $data['saas_renewal_date']])->save();
        $account = TenantAccount::query()->where('tenant_organization_id', $org->id)->first();
        // Renovar una cuenta ya activa solo mueve la fecha; en otro estado pasa por la acción.
        if ($account === null || $account->status !== 'active') {
            $this->move($org, 'active', 'Renovación de la suscripción');
        }
        $this->audit->record('tenant.renewed', 'organization', $org->id, null, ['saas_renewal_date' => $data['saas_renewal_date']]);

        return new TenantResource($org->refresh()->load(['saasPlan', 'tenantAccount.plan']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9\-]+$/', Rule::unique('organizations', 'slug')->whereNull('deleted_at')],
            'subdomain' => ['nullable', 'string', 'max:41', 'regex:/^[a-z0-9][a-z0-9-]{0,40}$/', Rule::unique('organizations', 'subdomain')->whereNull('deleted_at')],
            'country' => ['sometimes', 'string', 'size:2'],
            'saas_plan_id' => ['nullable', 'uuid', Rule::exists('saas_plans', 'id')->where(fn ($q) => $q->where('organization_id', $this->operatorOrgId())->where('status', 'active')->whereNull('deleted_at'))],
            'saas_renewal_date' => ['nullable', 'date'],
            'admin_name' => ['required', 'string', 'max:160'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
            // Sitio comercial del inquilino: ¿ya tiene web propia? y, opcional, qué plantilla elige.
            'has_commercial_site' => ['sometimes', 'boolean'],
            'commercial_site_url' => ['nullable', 'required_if:has_commercial_site,true', 'url', 'max:255'],
            'site_template_id' => ['nullable', 'uuid', Rule::exists('site_templates', 'id')->where(fn ($q) => $q->where('organization_id', $this->operatorOrgId())->where('status', 'published')->whereNull('deleted_at'))],
        ]);

        // Correo único en todo el sistema (Opción A): comprobación global y explícita.
        if (DB::table('users')->whereRaw('lower(email) = ?', [mb_strtolower($data['admin_email'])])->whereNull('deleted_at')->exists()) {
            throw ValidationException::withMessages(['admin_email' => [__('validation.unique', ['attribute' => 'admin_email'])]]);
        }

        $result = $this->provisioner->create($data);
        $org = $result['organization'];

        $this->audit->record('tenant.created', 'organization', $org->id, null,
            ['name' => $org->name, 'slug' => $org->slug],
            ['admin_email' => $result['admin']->email]);

        // Invitación al panel para el primer admin: enlace de un solo uso para fijar su
        // propia contraseña (el token es la credencial). Best-effort: el inquilino ya está
        // creado y comprometido; un fallo de correo no debe tumbar el alta. La contraseña
        // temporal del meta sigue como respaldo para entregar a mano.
        try {
            $this->invitations->send($result['admin']);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('No se pudo enviar la invitación al panel del nuevo inquilino.', [
                'organization_id' => $org->id,
                'admin_email' => $result['admin']->email,
                'error' => $e->getMessage(),
            ]);
        }

        return (new TenantResource($org->load('saasPlan')))
            ->additional(['meta' => [
                'admin' => ['id' => $result['admin']->id, 'email' => $result['admin']->email],
                // Se muestra UNA sola vez; el admin debe cambiarla al entrar.
                'temporary_password' => $result['temporary_password'],
                'brand' => ['id' => $result['brand']->id, 'name' => $result['brand']->name],
                'site_install' => $result['install'] !== null
                    ? ['id' => $result['install']->id, 'status' => $result['install']->status]
                    : null,
            ]])
            ->response()->setStatusCode(201);
    }

    public function suspend(Request $request, string $id): TenantResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        // No se revocan las sesiones: el inquilino suspendido sigue entrando en SOLO
        // LECTURA (pagar/exportar/ver/soporte); el middleware 423 bloquea sus escrituras
        // (RN-TEN-009). El pago validado reactiva la cuenta.
        return $this->moved($this->move($this->tenant($id), 'suspended', $data['reason'] ?? null));
    }

    public function reactivate(Request $request, string $id): TenantResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return $this->moved($this->move($this->tenant($id), 'active', $data['reason'] ?? null));
    }

    /** trial/past_due/suspended → active (docs/03 §32). */
    public function activate(Request $request, string $id): TenantResource
    {
        return $this->reactivate($request, $id);
    }

    /** trial/active/past_due/suspended → cancelled; el motivo es obligatorio. */
    public function cancel(Request $request, string $id): TenantResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->moved($this->move($this->tenant($id), 'cancelled', $data['reason']));
    }

    /** cancelled → closed (final): fija data_purge_after. */
    public function close(Request $request, string $id): TenantResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return $this->moved($this->move($this->tenant($id), 'closed', $data['reason'] ?? null));
    }

    public function changePlan(Request $request, string $id): TenantResource
    {
        $data = $request->validate([
            'saas_plan_id' => ['required', 'uuid', Rule::exists('saas_plans', 'id')->where(fn ($q) => $q->where('organization_id', $this->operatorOrgId())->where('status', 'active')->whereNull('deleted_at'))],
        ]);
        $org = $this->tenant($id);
        // RN-TEN-011: no se baja a un plan cuyo tope es menor que el consumo actual.
        app(PlanLimits::class)->assertCanChangePlan($org->id, $data['saas_plan_id']);
        $org->update(['saas_plan_id' => $data['saas_plan_id']]);
        // Fuente de verdad del plan: la cuenta canónica (W0). El espejo saas_plan_id ya quedó arriba.
        TenantAccount::query()->where('tenant_organization_id', $org->id)->update(['saas_plan_id' => $data['saas_plan_id']]);
        $this->audit->record('tenant.plan_changed', 'organization', $org->id, null, ['saas_plan_id' => $data['saas_plan_id']]);

        return new TenantResource($org->refresh()->load(['saasPlan', 'tenantAccount.plan']));
    }

    /**
     * Concede al inquilino una función que su plan no incluye (RN-TEN-022): crea (o
     * reutiliza) un complemento `saas_addons.kind=feature` del operador y una
     * concesión activa en `tenant_addons`. Idempotente. Permiso: tenancy.tenant.update.
     */
    public function grantFeature(Request $request, string $id): TenantResource
    {
        // Solo se concede lo implementado (no se vende una función vacía); retirar sí admite el catálogo completo.
        $data = $request->validate(['feature_code' => ['required', 'string', Rule::in(TenantFeatures::AVAILABLE)]]);
        $org = $this->tenant($id);
        $account = $this->accountFor($org);
        $code = $data['feature_code'];

        $addon = SaasAddon::query()->where('kind', 'feature')->where('feature_code', $code)->first()
            ?? SaasAddon::query()->create([
                'code' => 'feature_'.$code, 'name' => 'Función: '.$code, 'kind' => 'feature', 'feature_code' => $code,
                'price_minor' => 0, 'currency' => 'USD', 'billing_period' => 'one_time', 'status' => 'active',
            ]);

        $active = TenantAddon::query()->where('tenant_account_id', $account->id)->where('saas_addon_id', $addon->id)->where('status', 'active')->exists();
        if (! $active) {
            TenantAddon::query()->create(['tenant_account_id' => $account->id, 'saas_addon_id' => $addon->id, 'status' => 'active', 'starts_at' => now()]);
            $this->audit->record('tenant.feature_granted', 'organization', $org->id, null, ['feature' => $code]);
        }

        return new TenantResource($org->refresh()->load(['saasPlan', 'tenantAccount.plan']));
    }

    /** Retira una función concedida: cierra la(s) concesión(es) activa(s) de ese `feature_code`. */
    public function revokeFeature(string $id, string $code): TenantResource
    {
        if (! in_array($code, TenantFeatures::ALL, true)) {
            throw ProblemException::validation(['feature_code' => ['Función desconocida.']]);
        }
        $org = $this->tenant($id);
        $account = TenantAccount::query()->where('tenant_organization_id', $org->id)->first();
        if ($account !== null) {
            $addonIds = SaasAddon::query()->where('kind', 'feature')->where('feature_code', $code)->pluck('id');
            $closed = TenantAddon::query()->where('tenant_account_id', $account->id)->whereIn('saas_addon_id', $addonIds)->where('status', 'active')
                ->update(['status' => 'ended', 'ends_at' => now()]);
            if ($closed > 0) {
                $this->audit->record('tenant.feature_revoked', 'organization', $org->id, null, ['feature' => $code]);
            }
        }

        return new TenantResource($org->refresh()->load(['saasPlan', 'tenantAccount.plan']));
    }

    /** La cuenta canónica del inquilino; 422 claro si todavía no la tiene. */
    private function accountFor(Organization $org): TenantAccount
    {
        $account = TenantAccount::query()->where('tenant_organization_id', $org->id)->first();
        if ($account === null) {
            throw new ProblemException(422, 'tenant_account_missing', 'Este inquilino aún no tiene cuenta de suscripción.');
        }

        return $account;
    }

    /**
     * Pasa por la acción única de transición. Un inquilino anterior a la convergencia
     * (sin cuenta canónica) solo refleja el espejo de la organización.
     */
    private function move(Organization $org, string $to, ?string $reason): Organization
    {
        $account = TenantAccount::query()->where('tenant_organization_id', $org->id)->first();
        if ($account === null) {
            $this->transition->syncOrganizationMirror($org->id, $to);
            $this->audit->record('tenant.'.$to, 'organization', $org->id, null, null, ['reason' => $reason]);

            return $org;
        }
        ($this->transition)($account, $to, ['reason' => $reason, 'actor_type' => 'operator']);

        return $org;
    }

    private function moved(Organization $org): TenantResource
    {
        return new TenantResource($org->refresh()->load(['saasPlan', 'tenantAccount.plan']));
    }

    /** Un inquilino existente (nunca la propia operadora). */
    private function tenant(string $id): Organization
    {
        $org = Organization::query()->findOrFail($id);
        if ($org->is_operator) {
            throw ProblemException::forbidden('La organización operadora no es un inquilino gestionable.');
        }

        return $org;
    }

    private function operatorOrgId(): string
    {
        return app(\App\Shared\Organization\CurrentOrganization::class)->id();
    }
}
