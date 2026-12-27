<?php

declare(strict_types=1);

namespace App\Modules\Providers\Services;

use App\Modules\Providers\Contracts\OrgConnectorCredentials;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;

/**
 * Implementación de {@see OrgConnectorCredentials}: busca la cuenta de proveedor
 * ACTIVA de la organización cuyo conector coincide y está habilitado, y lee sus
 * credenciales de la Bóveda. Consulta sin el scope de organización y filtra por
 * `organization_id` explícito (el aprovisionamiento puede correr en otro contexto).
 */
final class OrgConnectorCredentialsResolver implements OrgConnectorCredentials
{
    public function __construct(private readonly VaultService $vault) {}

    public function forOrganization(string $organizationId, string $connector): ?array
    {
        $account = ProviderAccount::query()->withoutGlobalScope('organization')
            ->where('organization_id', $organizationId)
            ->where('connector', $connector)
            ->where('connector_enabled', true)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('created_at')
            ->first();

        if ($account === null) {
            return null;
        }

        return $this->forProviderAccount((string) $account->id);
    }

    public function forProviderAccount(string $providerAccountId): ?array
    {
        $creds = $this->vault->connectorCredentials('provider_account', $providerAccountId);

        return ($creds === null || $creds === []) ? null : $creds;
    }
}
