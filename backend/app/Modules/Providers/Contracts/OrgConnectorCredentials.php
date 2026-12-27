<?php

declare(strict_types=1);

namespace App\Modules\Providers\Contracts;

/**
 * Resuelve las credenciales (de la Bóveda) del `provider_account` de una
 * organización para un conector dado (`whm`, `contabo`, …). Es el punto por el que
 * otros módulos (p. ej. Services al aprovisionar) obtienen las credenciales POR
 * ORGANIZACIÓN sin acoplarse a los modelos de Providers ni a la Bóveda: nunca se
 * usa una credencial global del operador. Devuelve null si la organización no tiene
 * una cuenta activa con ese conector habilitado.
 */
interface OrgConnectorCredentials
{
    /**
     * @return array<string,string>|null  Credenciales del conector, o null si la org
     *                                     no tiene cuenta activa con ese conector.
     */
    public function forOrganization(string $organizationId, string $connector): ?array;

    /**
     * Credenciales (de la Bóveda) de un `provider_account` concreto, por id. A
     * diferencia de {@see forOrganization}, no elige la cuenta: la recibe ya
     * resuelta (p. ej. la que apunta una cuenta de herramienta de respaldos).
     *
     * @return array<string,string>|null  Credenciales, o null si no hay ninguna.
     */
    public function forProviderAccount(string $providerAccountId): ?array;
}
