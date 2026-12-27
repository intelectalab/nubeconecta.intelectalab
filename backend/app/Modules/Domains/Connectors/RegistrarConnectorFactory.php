<?php

declare(strict_types=1);

namespace App\Modules\Domains\Connectors;

use App\Modules\Domains\Contracts\RegistrarGateway;

/**
 * Resuelve el conector de cada registrador. A diferencia del VPS/hosting (un solo
 * proveedor por instalación), el sistema maneja varios registradores a la vez,
 * uno por `provider_account`. Por eso la selección es por nombre de proveedor y
 * las credenciales se pasan en la llamada (de la Bóveda), nunca del entorno.
 *
 * Un registrador sin conector por API (PoloDomains) o sin credenciales devuelve
 * `UnconfiguredRegistrarConnector`: el caso de uso lo resuelve en modo manual.
 */
final class RegistrarConnectorFactory
{
    /** Registradores con conector por API (los demás → modo manual). */
    public const SUPPORTED = ['namecheap', 'namesilo'];

    /** Llaves de credencial que cada conector espera (se guardan en la Bóveda, nunca en .env). */
    public const CREDENTIAL_FIELDS = [
        'namecheap' => ['api_user', 'api_key', 'username', 'client_ip'],
        'namesilo' => ['key'],
    ];

    /**
     * Llaves de credencial requeridas por un proveedor (vacío si no tiene conector por API).
     *
     * @return list<string>
     */
    public function credentialFields(string $provider): array
    {
        return self::CREDENTIAL_FIELDS[strtolower(trim($provider))] ?? [];
    }

    /**
     * @param  array<string, mixed>  $credentials  credenciales del `provider_account` (Bóveda)
     */
    public function for(string $provider, array $credentials = []): RegistrarGateway
    {
        return match (strtolower(trim($provider))) {
            'namecheap' => NamecheapConnector::make($credentials),
            'namesilo' => NameSiloConnector::make($credentials),
            SimulatedRegistrarConnector::PROVIDER => self::simulationAllowed() ? new SimulatedRegistrarConnector : new UnconfiguredRegistrarConnector($provider),
            default => new UnconfiguredRegistrarConnector($provider !== '' ? $provider : 'manual'),
        };
    }

    /** True si el proveedor tiene conector por API (aunque falten credenciales). */
    public function supports(string $provider): bool
    {
        $provider = strtolower(trim($provider));

        return in_array($provider, self::SUPPORTED, true) || ($provider === SimulatedRegistrarConnector::PROVIDER && self::simulationAllowed());
    }

    /** El registrador simulado nunca existe en producción: daría por registrado un dominio que no se compró. */
    public static function simulationAllowed(): bool
    {
        return ! app()->environment('production');
    }
}
