<?php

declare(strict_types=1);

namespace App\Shared\Authorization;

use Illuminate\Contracts\Session\Session;

/**
 * Estado "entrar a ver el tenant" (tenancy.tenant.impersonate): el superadmin
 * de la organización operadora ve el panel de un inquilino en SOLO LECTURA,
 * sin crear una sesión del inquilino ni tocar credenciales. Mientras está
 * activa, ApplyTenantImpersonation fija la organización del inquilino en la
 * petición y bloquea toda escritura (cualquier método que no sea de lectura).
 */
final class TenantImpersonationState
{
    private const KEY = 'hub.tenant_impersonation';

    /** Duración de la vista; al vencer, la sesión vuelve a la organización operadora. */
    public const MINUTES = 30;

    /** @return array{organization_id: string, started_at: int, expires_at: int} */
    public static function start(Session $session, string $organizationId): array
    {
        $state = [
            'organization_id' => $organizationId,
            'started_at' => now()->getTimestamp(),
            'expires_at' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ];
        $session->put(self::KEY, $state);

        return $state;
    }

    /** @return array{organization_id: string, started_at: int, expires_at: int}|null */
    public static function current(Session $session): ?array
    {
        $state = $session->get(self::KEY);
        if (! is_array($state) || ! is_string($state['organization_id'] ?? null)) {
            return null;
        }
        if (($state['expires_at'] ?? 0) <= now()->getTimestamp()) {
            $session->forget(self::KEY);

            return null;
        }

        return $state;
    }

    /** @return array{organization_id: string, started_at: int, expires_at: int}|null lo que había activo, para auditar el fin. */
    public static function stop(Session $session): ?array
    {
        $state = self::current($session);
        $session->forget(self::KEY);

        return $state;
    }
}
