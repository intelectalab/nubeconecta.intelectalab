<?php

declare(strict_types=1);

namespace App\Modules\Domains\Connectors;

use App\Modules\Domains\Contracts\RegistrarGateway;

/**
 * Registrador sin API o sin credenciales (p. ej. PoloDomains, docs/08 ficha 13):
 * no tiene capacidades y toda operación falla SIN tocar la red. El caso de uso lo
 * resuelve en modo manual (tarea asistida + importación por CSV).
 */
final class UnconfiguredRegistrarConnector implements RegistrarGateway
{
    public function __construct(private readonly string $provider = 'manual') {}

    public function provider(): string
    {
        return $this->provider;
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        return [];
    }

    public function checkAvailability(string $domain): array
    {
        return $this->error();
    }

    public function listDomains(): array
    {
        return $this->error();
    }

    public function getDomain(string $domain): array
    {
        return $this->error();
    }

    public function renew(string $domain, int $years, string $idempotencyKey): array
    {
        return $this->error();
    }

    public function setNameservers(string $domain, array $nameservers, string $idempotencyKey): array
    {
        return $this->error();
    }

    public function setLock(string $domain, bool $locked): array
    {
        return $this->error();
    }

    /** @return array{ok: false, error: string} */
    private function error(): array
    {
        return ['ok' => false, 'error' => "El registrador '{$this->provider}' no tiene conector por API (modo manual)."];
    }
}
