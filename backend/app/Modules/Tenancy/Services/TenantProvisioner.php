<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Brands\Models\Brand;
use App\Modules\Brands\Models\LegalEntity;
use App\Modules\Identity\Database\Seeders\IdentitySeeder;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\WebConnector\Models\SiteTemplate;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Organization\CurrentOrganization;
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
    ) {}

    /**
     * @param  array{name:string,slug:string,subdomain?:?string,country?:string,saas_plan_id?:?string,saas_renewal_date?:?string,admin_name:string,admin_email:string,has_commercial_site?:bool,commercial_site_url?:?string,site_template_id?:?string}  $data
     * @return array{organization:Organization,admin:User,temporary_password:string,brand:Brand,install:?SiteTemplateInstall}
     */
    public function create(array $data): array
    {
        $operatorOrgId = $this->current->idOrNull();

        // La plantilla elegida (si hay) vive en la org OPERADORA; se resuelve su
        // versión publicada ANTES de cambiar el contexto a la del inquilino.
        $templateVersion = $this->resolvePublishedVersion($data['site_template_id'] ?? null);

        try {
            return DB::transaction(function () use ($data, $templateVersion): array {
                $organization = Organization::query()->create([
                    'name' => $data['name'],
                    'slug' => $data['slug'],
                    'subdomain' => $data['subdomain'] ?? null,
                    'country' => $data['country'] ?? 'PE',
                    'is_operator' => false,
                    'kind' => 'tenant',   // M-TEN: inquilino (la guarda de tenant_accounts lo exige)
                    'saas_plan_id' => $data['saas_plan_id'] ?? null,
                    'saas_status' => 'active',
                    'saas_renewal_date' => $data['saas_renewal_date'] ?? null,
                ]);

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

                return ['organization' => $organization, 'admin' => $admin, 'temporary_password' => $temporaryPassword, 'brand' => $brand, 'install' => $install];
            });
        } finally {
            // Restaura el contexto del operador pase lo que pase (éxito o excepción).
            $this->current->set($operatorOrgId);
        }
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
