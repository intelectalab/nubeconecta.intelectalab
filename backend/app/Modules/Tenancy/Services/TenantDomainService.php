<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Support\TenantStatefulDomains;
use App\Shared\Audit\AuditLogger;
use App\Shared\Settings\SettingsReader;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Dominios propios del inquilino (M-TEN, W6; RN-TEN-014). Autoservicio: cada
 * inquilino administra SOLO los dominios de su propia cuenta (resuelta por la
 * organización de la sesión, sin IDOR). El alta genera el TXT (`verification_token`)
 * y el destino CNAME (`dns_target` = subdominio de plataforma del inquilino); la
 * verificación real y la emisión del certificado van en el tramo del job
 * `CheckTenantDomains`. No se puede quitar el subdominio de NubeConecta.
 */
final class TenantDomainService
{
    /** Tipos que el inquilino puede agregar (el subdominio de plataforma lo crea el alta). */
    public const ADDABLE_KINDS = ['custom_portal', 'custom_panel', 'custom_site'];

    public function __construct(
        private readonly CurrentOrganization $org,
        private readonly SettingsReader $settings,
        private readonly AuditLogger $audit,
        private readonly TenantDomainVerifier $verifier,
    ) {}

    /** La cuenta del inquilino del usuario de la sesión; un usuario sin cuenta (operador) → 404. */
    public function resolveAccountOrFail(): TenantAccount
    {
        return TenantAccount::query()
            ->withoutGlobalScope('organization')
            ->where('tenant_organization_id', $this->org->id())
            ->firstOr(fn () => throw ProblemException::notFound());
    }

    /** Dominios vivos de la cuenta (incluye el subdominio de plataforma; oculta los `removed`). */
    public function listForAccount(TenantAccount $account)
    {
        return TenantDomain::query()
            ->where('tenant_account_id', $account->id)
            ->where('status', '!=', 'removed')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Agrega un dominio propio: valida tipo y cupo, genera TXT y CNAME, y lo deja en
     * `pending_dns`. Un dominio ya vivo en cualquier cuenta → 409 (índice único de BD).
     */
    public function create(TenantAccount $account, string $hostname, string $kind): TenantDomain
    {
        if (! in_array($kind, self::ADDABLE_KINDS, true)) {
            throw ProblemException::validation(['kind' => ['El tipo de dominio no es válido.']]);
        }

        $hostname = strtolower(trim($hostname));
        $max = $this->settings->int('tenancy.domains.max_custom_domains', 3);
        $live = TenantDomain::query()
            ->where('tenant_account_id', $account->id)
            ->whereIn('kind', self::ADDABLE_KINDS)
            ->where('status', '!=', 'removed')
            ->count();
        if ($live >= $max) {
            throw new ProblemException(422, 'max_custom_domains', "Alcanzaste el máximo de {$max} dominios propios de tu plan.");
        }

        try {
            $domain = TenantDomain::query()->create([
                'tenant_account_id' => $account->id,
                'hostname' => $hostname,
                'kind' => $kind,
                'status' => 'pending_dns',
                'verification_token' => Str::random(40),
                'dns_target' => $this->platformHostFor($account),
                'ssl_status' => 'pending',
            ]);
        } catch (QueryException $e) {
            // tenant_domains_hostname_live: un mismo dominio no puede estar vivo en dos cuentas.
            if ($this->isUniqueViolation($e)) {
                throw new ProblemException(409, 'domain_in_use', 'Ese dominio ya está en uso. Verifica que sea tuyo o quítalo de donde esté.');
            }
            throw $e;
        }

        $this->audit->record('tenancy.tenant_domain.created', 'tenant_domain', (string) $domain->id, null, [
            'hostname' => $hostname, 'kind' => $kind,
        ]);

        return $domain;
    }

    /**
     * Pide la verificación DNS de un dominio propio (manual, desde el panel del
     * inquilino): lo pasa a `verifying` (reintento si estaba `failed`) y corre el
     * chequeo al momento. Un dominio ajeno o el subdominio de plataforma → 404.
     */
    public function requestVerification(TenantAccount $account, string $id): TenantDomain
    {
        $domain = TenantDomain::query()
            ->where('tenant_account_id', $account->id)
            ->whereIn('kind', self::ADDABLE_KINDS)
            ->whereIn('status', ['pending_dns', 'verifying', 'failed'])
            ->findOr($id, fn () => throw ProblemException::notFound());

        if ($domain->status === 'failed') {
            $domain->forceFill(['status' => 'verifying', 'failure_reason' => null])->save();
        }
        $this->verifier->check($domain);

        return $domain->refresh();
    }

    /** Quita un dominio propio (→ `removed`); nunca el subdominio de NubeConecta. Ajeno → 404. */
    public function remove(TenantAccount $account, string $id): void
    {
        $domain = TenantDomain::query()
            ->where('tenant_account_id', $account->id)
            ->where('status', '!=', 'removed')
            ->findOr($id, fn () => throw ProblemException::notFound());

        if ($domain->kind === 'platform_subdomain') {
            throw new ProblemException(422, 'platform_subdomain_protected', 'No se puede quitar el subdominio de NubeConecta.');
        }

        $before = ['status' => $domain->status];
        $domain->forceFill(['status' => 'removed'])->save();
        TenantStatefulDomains::forget();
        $this->audit->record('tenancy.tenant_domain.removed', 'tenant_domain', (string) $domain->id, $before, ['status' => 'removed']);
    }

    /** Subdominio de plataforma del inquilino, destino del CNAME de sus dominios propios. */
    private function platformHostFor(TenantAccount $account): string
    {
        $platform = (string) $this->settings->get('tenancy.platform_domain', 'nubeconecta.com');
        // get() devuelve el valor del catálogo/BD; el fallback cubre entornos sin la fila sembrada.

        return trim((string) $account->subdomain).'.'.$platform;
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return (string) ($e->getCode()) === '23505'
            || str_contains(strtolower($e->getMessage()), 'unique')
            || str_contains(strtolower($e->getMessage()), 'duplicate');
    }
}
