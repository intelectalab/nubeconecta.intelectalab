<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\VpsGateway;

/** Contabo sin credenciales (CONTABO_*): toda operación falla sin red. */
final class UnconfiguredContaboConnector implements VpsGateway
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function createInstance(array $params): array
    {
        return $this->error();
    }

    public function getInstance(string $instanceId): array
    {
        return $this->error();
    }

    public function listImages(): array
    {
        return $this->error();
    }

    public function createSecret(string $name, string $type, string $value): array
    {
        return $this->error();
    }

    /** @return array{ok: false, error: string} */
    private function error(): array
    {
        return ['ok' => false, 'error' => 'El conector de VPS (Contabo) no está configurado.'];
    }
}
