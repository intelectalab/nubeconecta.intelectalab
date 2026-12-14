<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/**
 * Pasarela hacia WHM/cPanel (WHM API 1). Todas las operaciones devuelven
 * {ok: bool, external_id?: string, raw?: array, error?: string} y NUNCA lanzan
 * por fallos de red o de la API: el llamador decide qué hacer con `ok=false`.
 */
interface WhmGateway
{
    /**
     * @param  array{plan: string, domain: string, username: string, password: string, contactemail?: string}  $params
     * @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string}
     */
    public function createAccount(array $params): array;

    /** @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string} */
    public function suspendAccount(string $username): array;

    /** @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string} */
    public function unsuspendAccount(string $username): array;

    /** @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string} */
    public function changePackage(string $username, string $package): array;

    /** @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string} */
    public function terminateAccount(string $username): array;

    /** @return array<string, mixed>|null datos de la cuenta o null si no existe / no se pudo consultar */
    public function accountSummary(string $username): ?array;

    /**
     * Sesión de un solo uso para entrar al panel (cPanel) de la cuenta sin pedir contraseña.
     *
     * @return array{ok: bool, url?: string, error?: string}
     */
    public function createUserSession(string $username, string $service = 'cpaneld'): array;
}
