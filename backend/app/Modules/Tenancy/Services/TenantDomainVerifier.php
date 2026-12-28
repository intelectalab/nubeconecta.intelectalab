<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Tenancy\Events\TenantDomainActivated;
use App\Modules\Tenancy\Events\TenantDomainFailed;
use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Support\DnsResolver;
use App\Modules\Tenancy\Support\TenantStatefulDomains;
use App\Shared\Audit\AuditLogger;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;

/**
 * Verifica un dominio propio del inquilino (M-TEN, máquina 34; RN-TEN-014): consulta
 * el TXT (`nubeconecta-verify=<token>`) y el CNAME (a `dns_target`). Si ambos
 * coinciden → `active` con el certificado (TLS bajo demanda en el proxy, por eso
 * `ssl_status=issued`). Si no verifica en `tenancy.domains.verification_max_hours`
 * horas desde el alta → `failed` con motivo. No depende de la organización de la
 * sesión: opera sobre el dominio que recibe, por eso lo usan tanto el endpoint del
 * inquilino como el job `CheckTenantDomains` (que corre sin contexto de petición).
 */
final class TenantDomainVerifier
{
    private const CUSTOM_KINDS = ['custom_portal', 'custom_panel', 'custom_site'];

    public function __construct(
        private readonly DnsResolver $dns,
        private readonly SettingsReader $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function check(TenantDomain $domain): void
    {
        if (! in_array($domain->kind, self::CUSTOM_KINDS, true) || ! in_array($domain->status, ['pending_dns', 'verifying'], true)) {
            return;
        }

        // pending_dns → verifying (automático o pedido); registra el intento.
        $domain->forceFill(['status' => 'verifying', 'last_checked_at' => now()]);

        $token = (string) $domain->verification_token;
        $txtOk = false;
        // El TXT vive en `_nubeconecta-verify.<hostname>`, no en el hostname, para que
        // pueda convivir con el CNAME del dominio en cualquier proveedor de DNS.
        foreach ($this->dns->txtRecords(TenantDomain::VERIFY_TXT_PREFIX.$domain->hostname) as $txt) {
            if (str_contains($txt, TenantDomain::VERIFY_TXT_VALUE_PREFIX.$token)) {
                $txtOk = true;
                break;
            }
        }
        $cname = $this->dns->cnameTarget($domain->hostname);
        $cnameOk = $cname !== null && rtrim(strtolower($cname), '.') === rtrim(strtolower((string) $domain->dns_target), '.');

        if ($txtOk && $cnameOk) {
            $domain->forceFill(['status' => 'active', 'verified_at' => now(), 'ssl_status' => 'issued', 'failure_reason' => null])->save();
            TenantStatefulDomains::forget();
            event(new TenantDomainActivated($domain));
            $this->audit->record('tenancy.tenant_domain.activated', 'tenant_domain', (string) $domain->id, null, ['status' => 'active'], [], null, ['type' => 'system'], (string) $domain->organization_id);

            return;
        }

        $maxHours = $this->settings->int('tenancy.domains.verification_max_hours', 72);
        if (CarbonImmutable::parse($domain->created_at)->addHours($maxHours)->isPast()) {
            $reason = match (true) {
                ! $txtOk && ! $cnameOk => 'No encontramos el TXT ni el CNAME; revisa los registros en tu DNS.',
                ! $txtOk => 'Falta o no coincide el registro TXT de verificación.',
                default => 'Falta o no coincide el CNAME al destino indicado.',
            };
            $domain->forceFill(['status' => 'failed', 'failure_reason' => $reason])->save();
            TenantStatefulDomains::forget();
            event(new TenantDomainFailed($domain, $reason));
            $this->audit->record('tenancy.tenant_domain.failed', 'tenant_domain', (string) $domain->id, null, ['status' => 'failed', 'reason' => $reason], [], null, ['type' => 'system'], (string) $domain->organization_id);

            return;
        }

        // Aún en plazo: queda en verifying con el último chequeo registrado.
        $domain->save();
    }
}
