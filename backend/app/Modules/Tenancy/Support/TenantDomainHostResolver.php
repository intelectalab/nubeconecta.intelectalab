<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Illuminate\Support\Facades\DB;

/**
 * Resuelve un host al dominio propio ACTIVO (verificado por DNS + certificado ACME emitido)
 * de un inquilino ACTIVO (W6, RN-TEN-014). Es un lector sin estado y sin sesión que usan:
 *  - `/internal/tls-check` (Caddy pregunta aquí antes de emitir el certificado del dominio),
 *  - el enrutado por host de la raíz (dominio propio → panel o portal del inquilino),
 *  - `ResolveTenantFromHost` (branding del login servido en el dominio propio).
 *
 * Un dominio de un inquilino suspendido o no verificado no resuelve, igual que el subdominio
 * de plataforma (misma regla de `organizations.status = 'active'`).
 */
final class TenantDomainHostResolver
{
    /**
     * Dominio propio activo (`custom_portal`/`custom_panel`) de un inquilino activo cuyo
     * hostname es exactamente $host; null si no lo hay.
     *
     * @return object{organization_id:string,kind:string}|null
     */
    public static function activeCustom(string $host): ?object
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return null;
        }

        return self::activeCustomQuery()
            ->where('d.hostname', $host)
            ->first();
    }

    /**
     * Hostname del dominio propio de PORTAL activo (`custom_portal`) de un inquilino
     * activo, dado su `organization_id`; null si no tiene uno. Es el inverso de
     * `activeCustom`: lo usa Identity para que el enlace del correo de invitación /
     * restablecimiento del cliente apunte al dominio del inquilino (W6) y no al host
     * global de plataforma. Si un inquilino tuviera más de uno, el más reciente.
     */
    public static function activePortalHostForOrganization(string $organizationId): ?string
    {
        return self::activeHostForOrganization($organizationId, 'custom_portal');
    }

    /** Hostname propio activo de un tipo (`custom_portal` o `custom_site`) de la organización; el más reciente. */
    public static function activeHostForOrganization(string $organizationId, string $kind): ?string
    {
        $organizationId = trim($organizationId);
        if ($organizationId === '') {
            return null;
        }

        return self::activeCustomQuery()
            ->where('d.organization_id', $organizationId)
            ->where('d.kind', $kind)
            ->orderByDesc('d.verified_at')
            ->select('d.hostname') // la consulta compartida trae varias columnas; value() tomaría la primera
            ->value('d.hostname');
    }

    /**
     * Consulta base compartida (UNA sola regla): dominios propios activos de inquilinos
     * activos. La usan `activeCustom` y el conjunto stateful de Sanctum, para que
     * "certificado emitido" y "sesión permitida" nunca diverjan.
     */
    public static function activeCustomQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('tenant_domains as d')
            ->join('organizations as o', 'o.id', '=', 'd.organization_id')
            ->where('d.status', 'active')
            ->whereIn('d.kind', ['custom_portal', 'custom_panel', 'custom_site'])
            ->where('o.kind', 'tenant')
            ->where('o.status', 'active')
            ->whereNull('o.deleted_at')
            ->select('d.organization_id', 'd.kind', 'd.hostname');
    }
}
