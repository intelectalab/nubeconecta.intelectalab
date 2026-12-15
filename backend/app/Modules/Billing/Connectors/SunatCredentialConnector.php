<?php

declare(strict_types=1);

namespace App\Modules\Billing\Connectors;

/**
 * Conector de credenciales de facturación electrónica (SUNAT / OSE-PSE) para
 * "Servicios externos". SOLO guarda y valida el FORMATO de las credenciales SOL en
 * la Bóveda, listas para cuando se construya la emisión real (D-01, OSE/PSE por
 * elegir). NO emite ni contacta a SUNAT: la emisión sigue simulada
 * (FakeEInvoiceConnector) hasta activar la integración real.
 */
final class SunatCredentialConnector
{
    /** @param array<string, mixed> $credentials ruc, sol_user, sol_password */
    public function __construct(private readonly array $credentials) {}

    /** @param array<string, mixed> $credentials */
    public static function withCredentials(array $credentials): self
    {
        return new self($credentials);
    }

    /**
     * Valida el formato de las credenciales (no emite, no contacta a SUNAT).
     *
     * @return array{ok: bool, version?: ?string, capabilities?: list<string>, count?: ?int, error?: string}
     */
    public function testConnection(): array
    {
        $ruc = preg_replace('/\D/', '', (string) ($this->credentials['ruc'] ?? ''));
        $user = trim((string) ($this->credentials['sol_user'] ?? ''));
        $pass = trim((string) ($this->credentials['sol_password'] ?? ''));

        if (strlen((string) $ruc) !== 11) {
            return ['ok' => false, 'error' => 'El RUC debe tener 11 dígitos.'];
        }
        if ($user === '' || $pass === '') {
            return ['ok' => false, 'error' => 'Faltan el usuario y/o la clave SOL.'];
        }

        return [
            'ok' => true,
            'version' => 'credenciales guardadas · emisión pendiente de activar',
            'capabilities' => ['facturación electrónica (pendiente)'],
            'count' => null,
        ];
    }
}
