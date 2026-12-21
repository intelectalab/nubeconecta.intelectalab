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
     * Consulta base compartida (UNA sola regla): dominios propios activos de inquilinos
     * activos. La usan `activeCustom` y el conjunto stateful de Sanctum, para que
     * "certificado emitido" y "sesión permitida" nunca diverjan.
     */
    public static function activeCustomQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('tenant_domains as d')
            ->join('organizations as o', 'o.id', '=', 'd.organization_id')
            ->where('d.status', 'active')
            ->whereIn('d.kind', ['custom_portal', 'custom_panel'])
            ->where('o.kind', 'tenant')
            ->where('o.status', 'active')
            ->whereNull('o.deleted_at')
            ->select('d.organization_id', 'd.kind', 'd.hostname');
    }
}
