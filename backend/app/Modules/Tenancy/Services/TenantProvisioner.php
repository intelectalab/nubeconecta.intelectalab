<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Billing\Database\Seeders\BillingSeeder;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\LegalEntity;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantLifecycleEvent;
use App\Modules\WebConnector\Models\SiteTemplate;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Alta de un inquilino (multitenancy Fase 1): crea su organización, siembra sus
 * roles de sistema y crea su primer administrador. El catálogo de permisos es
 * global (ya sembrado por IdentitySeeder::run).
 *
 * Además le crea su MARCA inicial (y una entidad legal con datos fiscales a
 * completar) para que pueda operar y vender con su marca. Si en el alta eligió una
 * plantilla de sitio, se registra su instalación (modo manual) al instante.
 *
 * Durante el alta se cambia la organización operadora de la petición a la del
 * inquilino nuevo (para sembrar roles y crear el admin/marca en su contexto) y se
 * restaura siempre la del operador al terminar.
 */
final class TenantProvisioner
{
    public function __construct(
        private readonly CurrentOrganization $current,
        private readonly IdentitySeeder $seeder,
        private readonly SiteTemplateService $siteTemplates,
        private readonly SettingsReader $settings,
        private readonly BillingSeeder $billing,
    ) {}

    /** La tasa vigente la toma de la operadora (mismo país); nunca se escribe en el código. */
    private function copyTaxRate(Organization $organization, ?string $operatorOrgId): void
    {
        $today = now()->toDateString();
        $rate = $operatorOrgId === null ? null : Platform::crossOrg(fn () => DB::table('tax_rates')->where('organization_id', $operatorOrgId)->where('code', 'igv')->where('country', $organization->country)
            ->where('effective_from', '<=', $today)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))->orderByDesc('effective_from')->first());
        if ($rate !== null) {
            DB::table('tax_rates')->insertOrIgnore(['id' => (string) Str::uuid7(), 'organization_id' => $organization->id, 'code' => 'igv', 'name' => $rate->name, 'country' => $rate->country, 'rate_percent' => $rate->rate_percent, 'effective_from' => $rate->effective_from]);
        }
    }

    /**
     * @param  array{name:string,slug:string,subdomain?:?string,country?:string,saas_plan_id?:?string,saas_renewal_date?:?string,admin_name:string,admin_email:string,has_commercial_site?:bool,commercial_site_url?:?string,site_template_id?:?string,skip_account?:bool,account_status?:string,trial_ends_at?:mixed,billing_cycle?:string}  $data
     * @return array{organization:Organization,admin:User,temporary_password:string,brand:Brand,install:?SiteTemplateInstall,account:?TenantAccount}
     */
    public function create(array $data): array
    {
        $operatorOrgId = $this->current->idOrNull();

        // La plantilla elegida (si hay) vive en la org OPERADORA; se resuelve su
        // versión publicada ANTES de cambiar el contexto a la del inquilino.
        $templateVersion = $this->resolvePublishedVersion($data['site_template_id'] ?? null);

        try {
            return DB::transaction(function () use ($data, $templateVersion, $operatorOrgId): array {
                $organization = Organization::query()->create([
                    'name' => $data['name'],
                    'slug' => $data['slug'],
                    'subdomain' => $data['subdomain'] ?? null,
                    'country' => $data['country'] ?? 'PE',
                    'is_operator' => false,
                    'kind' => 'tenant',   // M-TEN: inquilino (la guarda de tenant_accounts lo exige)
                    'saas_plan_id' => $data['saas_plan_id'] ?? null,
                    // Espejo del estado de la cuenta (que nace en prueba salvo que se indique otro).
                    'saas_status' => ($data['skip_account'] ?? false) ? 'active' : (in_array($data['account_status'] ?? 'trial', ['trial'], true) ? 'trial' : 'active'),
                    'saas_renewal_date' => $data['saas_renewal_date'] ?? null,
                ]);

                // Cuenta de suscripción canónica (M-TEN, convergencia W0). Se crea AQUÍ para
                // ambos caminos de alta; el autoregistro (ProvisionTenant) pasa skip_account
                // porque la crea él mismo con sus datos (prueba, dominio de plataforma, evento).
                // El contexto sigue siendo el OPERADOR (seedRolesFor aún no se ha llamado), así
                // que el scope rellena tenant_accounts.organization_id con la operadora.
                $account = ($data['skip_account'] ?? false)
                    ? null
                    : $this->createAccount($organization, $data, $operatorOrgId);

                // Siembra los roles de sistema del inquilino (fija CurrentOrganization al nuevo).
                $this->seeder->seedRolesFor($organization->id);

                // Primer administrador del inquilino. Contraseña temporal de un solo uso:
                // debe cambiarla al entrar (must_change_password) y enrolar 2FA.
                $temporaryPassword = Str::password(16);
                $admin = new User(['name' => $data['admin_name'], 'email' => $data['admin_email'], 'type' => 'staff']);
                $admin->forceFill([
                    'organization_id' => $organization->id,
                    'password_hash' => Hash::make($temporaryPassword),
                    'password_changed_at' => now(),
                    'must_change_password' => true,
                ])->save();

                $adminRole = Role::query()->withoutGlobalScope('organization')
                    ->where('organization_id', $organization->id)->where('code', 'admin')->firstOrFail();
                $admin->roles()->attach($adminRole->id, ['organization_id' => $organization->id]);

                // Marca inicial del inquilino (el contexto ya es su organización, así que
                // organization_id se rellena solo). Entidad legal con datos fiscales a
                // completar: la marca exige una y el inquilino aún no dio su RUC.
                $legalEntity = LegalEntity::query()->create([
                    'legal_name' => $data['name'],
                    'tax_id_type' => 'ruc',
                    'tax_id' => 'POR-COMPLETAR',
                    'country' => $data['country'] ?? 'PE',
                    'currency' => 'PEN',
                ]);

                $hasSite = (bool) ($data['has_commercial_site'] ?? false);
                $brand = Brand::query()->create([
                    'code' => $data['slug'],
                    'name' => $data['name'],
                    'domain' => $hasSite ? ($data['commercial_site_url'] ?? null) : null,
                    'default_legal_entity_id' => $legalEntity->id,
                    'status' => 'active',
                    'locale' => 'es',
                ]);

                // Sin medios de pago ni IGV la empresa no puede cobrar ni emitir, y no hay pantalla para crearlos.
                $this->billing->seed(BillingSeeder::TENANT);
                $this->copyTaxRate($organization, $operatorOrgId);

                // Instalación de la plantilla elegida (modo manual: queda en cola y el
                // equipo la arma/publica). Best-effort: no debe tumbar el alta.
                $install = null;
                if ($templateVersion !== null) {
                    try {
                        $install = $this->siteTemplates->createInstall($brand->id, $templateVersion, 'tenant-onboarding:'.$brand->id);
                    } catch (\Throwable $e) {
                        Log::warning('No se pudo crear la instalación de plantilla en el alta del inquilino.', ['brand_id' => $brand->id, 'error' => $e->getMessage()]);
                    }
                }

                return ['organization' => $organization, 'admin' => $admin, 'temporary_password' => $temporaryPassword, 'brand' => $brand, 'install' => $install, 'account' => $account];
            });
        } finally {
            // Restaura el contexto del operador pase lo que pase (éxito o excepción).
            $this->current->set($operatorOrgId);
        }
    }

    /**
     * Crea la cuenta de suscripción canónica del inquilino en la operadora. Requiere
     * un plan (la columna es NOT NULL): usa el del alta o, si no, el primer plan activo
     * de la operadora. Si la operadora no tiene planes, no la crea (best-effort) y lo
     * registra: el alta no debe caer por esto.
     *
     * @param  array<string,mixed>  $data
     */
    private function createAccount(Organization $organization, array $data, ?string $operatorOrgId): ?TenantAccount
    {
        $planId = $data['saas_plan_id'] ?? $this->defaultOperatorPlanId($operatorOrgId);
        if ($planId === null) {
            Log::warning('Inquilino creado sin cuenta de suscripción: la operadora no tiene planes activos.', ['organization_id' => $organization->id]);

            return null;
        }

        $status = (string) ($data['account_status'] ?? 'trial');
        $now = now();
        $attrs = [
            'tenant_organization_id' => $organization->id,
            'legal_name' => $data['name'],
            'country' => $data['country'] ?? 'PE',
            'contact_name' => $data['admin_name'],
            'contact_email' => $data['admin_email'],
            'subdomain' => $this->accountSubdomain($data),
            'saas_plan_id' => $planId,
            'billing_cycle' => (string) ($data['billing_cycle'] ?? 'monthly'),
            'status' => $status,
        ];
        // Timestamps que exigen los CHECK de la tabla según el estado.
        if ($status === 'trial') {
            $trialDays = max(1, $this->settings->int('tenancy.trial_days', 14));
            $attrs['trial_ends_at'] = $data['trial_ends_at'] ?? $now->copy()->addDays($trialDays);
        }
        if (in_array($status, ['active', 'past_due'], true)) {
            $attrs['activated_at'] = $now;
        }

        $account = TenantAccount::query()->create($attrs);

        TenantLifecycleEvent::query()->create([
            'tenant_account_id' => $account->id,
            'from_status' => null,
            'to_status' => $status,
            'reason' => 'Alta del inquilino',
            'actor_type' => 'system',
        ]);

        return $account;
    }

    /** Primer plan activo de la operadora (para no dejar al inquilino sin cuenta). */
    private function defaultOperatorPlanId(?string $operatorOrgId): ?string
    {
        $q = SaasPlan::query()->withoutGlobalScope('organization')->where('status', 'active')->whereNull('deleted_at');
        if ($operatorOrgId !== null) {
            $q->where('organization_id', $operatorOrgId);
        }

        return $q->orderBy('created_at')->value('id');
    }

    /**
     * Subdominio válido para tenant_accounts (3–30, empieza/termina alfanumérico).
     * Usa el del alta si cumple; si no, lo deriva del slug.
     *
     * @param  array<string,mixed>  $data
     */
    private function accountSubdomain(array $data): string
    {
        $candidate = (string) ($data['subdomain'] ?? '');
        if (preg_match('/^[a-z0-9]([a-z0-9-]{1,28}[a-z0-9])$/', $candidate) === 1) {
            return $candidate;
        }

        $base = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($data['slug'] ?? 'tenant')));
        $base = trim((string) $base, '-');
        $base = substr($base, 0, 30);
        $base = rtrim($base, '-');
        if (strlen($base) < 3) {
            $base = str_pad($base, 3, '0');
        }

        return $base;
    }

    /** Resuelve la versión publicada de la plantilla elegida (catálogo del operador); null si no se eligió. */
    private function resolvePublishedVersion(?string $siteTemplateId): ?SiteTemplateVersion
    {
        if ($siteTemplateId === null || $siteTemplateId === '') {
            return null;
        }

        $template = SiteTemplate::query()->where('id', $siteTemplateId)->where('status', 'published')->first();
        if ($template === null) {
            return null;
        }

        return SiteTemplateVersion::query()
            ->where('site_template_id', $template->id)
            ->where('status', 'published')
            ->first();
    }
}
