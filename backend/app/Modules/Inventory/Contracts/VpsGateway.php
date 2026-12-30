<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/**
 * Pasarela hacia el proveedor de VPS (Contabo). Las operaciones devuelven un
 * arreglo con `ok` y NUNCA lanzan por fallos de red o de la API: el llamador
 * decide qué hacer con `ok=false`. Crear una instancia es una COMPRA REAL.
 */
interface VpsGateway
{
    public function isConfigured(): bool;

    /**
     * @param  array{productId: string, imageId: string, region: string, period: int, displayName: string, defaultUser?: string, sshKeys?: list<int>, rootPassword?: int}  sshKeys/rootPassword son secretId de la API de Secrets de Contabo, no valores crudos  $params
     * @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string} external_id = instanceId
     */
    public function createInstance(array $params): array;

    /** @return array{ok: bool, status?: string, ipv4?: ?string, raw?: array<string, mixed>, error?: string} */
    public function getInstance(string $instanceId): array;

    /**
     * Lista las imágenes de sistema operativo que ofrece el proveedor (solo lectura; para
     * mostrarlas al comprar un VPS). No crea ni modifica nada. `id` es la referencia del
     * proveedor (p. ej. imageId de Contabo), que luego se pasa como imagen al crear la instancia.
     *
     * @return array{ok: bool, images?: list<array{id: string, label: string}>, error?: string}
     */
    public function listImages(): array;

    /**
     * Crea un secreto en la API de Secrets de Contabo (para la clave root o la
     * llave SSH que luego se referencia por `secret_id` al crear la instancia).
     *
     * @param  'password'|'ssh'  $type
     * @return array{ok: bool, secret_id?: int, raw?: array<string, mixed>, error?: string}
     */
    public function createSecret(string $name, string $type, string $value): array;
}
