<?php

declare(strict_types=1);

namespace App\Modules\Vault\Contracts;

/**
 * Secretos de firma (HMAC) guardados en la bóveda, para uso del SISTEMA (no una
 * revelación humana con concesión y MFA). Lo consume AUT para firmar los webhooks
 * salientes. El valor en claro solo se devuelve al crear/rotar (para enseñárselo al
 * integrador una vez) y al firmar cada entrega; nunca sale en listados ni se registra.
 */
interface SigningSecretStore
{
    /**
     * Crea un secreto de firma para un dueño (p. ej. un webhook_endpoint) en la
     * organización actual y devuelve su id y el valor en claro recién generado.
     *
     * @return array{secret_id: string, plaintext: string}
     */
    public function createSigningSecret(string $ownerType, string $ownerId, string $name): array;

    /** Rota el valor del secreto y devuelve el nuevo valor en claro. */
    public function rotateSigningSecret(string $secretId): string;

    /** Devuelve el valor en claro para firmar (uso del sistema). */
    public function revealSigningSecret(string $secretId): string;

    /** Da de baja (borrado lógico) el secreto al eliminar su dueño. */
    public function deleteSigningSecret(string $secretId): void;
}
