<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\WhmGateway;

/** WHM sin credenciales (WHM_HOST/WHM_USERNAME/WHM_API_TOKEN): toda operación falla sin red. */
final class UnconfiguredWhmConnector implements WhmGateway
{
    public function createAccount(array $params): array
    {
        return $this->error();
    }

    public function suspendAccount(string $username): array
    {
        return $this->error();
    }

    public function unsuspendAccount(string $username): array
    {
        return $this->error();
    }

    public function changePackage(string $username, string $package): array
    {
        return $this->error();
    }

    public function terminateAccount(string $username): array
    {
        return $this->error();
    }

    public function accountSummary(string $username): ?array
    {
        return null;
    }

    public function createUserSession(string $username, string $service = 'cpaneld'): array
    {
        return $this->error();
    }

    /** @return array{ok: false, error: string} */
    private function error(): array
    {
        return ['ok' => false, 'error' => 'whm_not_configured'];
    }
}
