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

    /**
     * @param  array<string, mixed>  $credentials  credenciales del `provider_account` (Bóveda)
     */
    public function for(string $provider, array $credentials = []): RegistrarGateway
    {
        return match (strtolower(trim($provider))) {
            'namecheap' => NamecheapConnector::make($credentials),
            'namesilo' => NameSiloConnector::make($credentials),
            default => new UnconfiguredRegistrarConnector($provider !== '' ? $provider : 'manual'),
        };
    }

    /** True si el proveedor tiene conector por API (aunque falten credenciales). */
    public function supports(string $provider): bool
    {
        return in_array(strtolower(trim($provider)), self::SUPPORTED, true);
    }
}
