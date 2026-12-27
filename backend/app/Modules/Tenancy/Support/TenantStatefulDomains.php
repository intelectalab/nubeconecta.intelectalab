<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conjunto de hosts de dominios propios ACTIVOS de inquilinos ACTIVOS que Sanctum debe
 * tratar como "stateful" (cookie de sesión), W6. Usa la MISMA regla que `/internal/tls-check`
 * (`TenantDomainHostResolver::activeCustomQuery`): certificado emitido = sesión permitida,
 * salvo el dominio de la web comercial (`custom_site`): ahí corren códigos de terceros y nunca se acepta la sesión del panel.
 * Cerrado por defecto: ante cualquier fallo de caché o BD responde false.
 */
final class TenantStatefulDomains
{
    public const CACHE_KEY = 'tenancy:stateful_hosts';

    /** TTL técnico (no de negocio); los cambios de estado invalidan con forget() al instante. */
    private const TTL_SECONDS = 60;

    public static function isStateful(string $host): bool
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            return false;
        }

        try {
            /** @var array<int,string> $hosts */
            $hosts = Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, static fn (): array => TenantDomainHostResolver::activeCustomQuery()->where('d.kind', '<>', 'custom_site')
                ->pluck('d.hostname')
                ->map(static fn ($h): string => strtolower((string) $h))
                ->unique()
                ->values()
                ->all());

            return in_array($host, $hosts, true);
        } catch (Throwable $e) {
            Log::error('tenancy.stateful_hosts_failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            Log::error('tenancy.stateful_hosts_forget_failed', ['error' => $e->getMessage()]);
        }
    }
}
