<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Contracts\RegistrarGateway;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use Illuminate\Support\Facades\DB;

/**
 * Cablea el conector de un registrador con sus credenciales de la Bóveda y
 * sincroniza los dominios de una cuenta de proveedor. La sincronización es SOLO
 * LECTURA contra el registrador (getDomain por dominio local): trae vencimiento,
 * bloqueo y nameservers reales y los sella localmente; nunca registra, renueva ni
 * cambia nada en el registrador (eso iría con write_enabled + permiso approve).
 */
final class RegistrarSyncService
{
    public function __construct(
        private readonly RegistrarConnectorFactory $factory,
        private readonly VaultService $vault,
    ) {}

    /** Construye el conector de la cuenta con sus credenciales de la Bóveda (lectura de sistema). */
    public function connectorFor(ProviderAccount $account): RegistrarGateway
    {
        $credentials = $this->vault->connectorCredentials('provider_account', (string) $account->id) ?? [];

        return $this->factory->for((string) $account->connector, $credentials);
    }

    /**
     * Prueba la conexión real: lista los dominios de la cuenta (confirma que la
     * credencial es válida y pertenece a una cuenta real). No modifica nada.
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: int, error?: string}
     */
    public function testConnection(ProviderAccount $account): array
    {
        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }

        $result = $connector->listDomains();

        return [
            'ok' => $result['ok'],
            'capabilities' => $connector->capabilities(),
            'count' => isset($result['domains']) ? count($result['domains']) : null,
            'error' => $result['error'] ?? null,
        ];
    }

    /**
     * Sincroniza los dominios locales de la cuenta con el registrador (solo lectura).
     *
     * @return array{ok: bool, domains?: int, updated?: int, failed?: int, error?: string}
     */
    public function sync(ProviderAccount $account): array
    {
        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }

        $domains = Domain::query()->where('provider_account_id', $account->id)->get();
        $updated = 0;
        $failed = 0;

        foreach ($domains as $domain) {
            $info = $connector->getDomain((string) $domain->name);
            if (! ($info['ok'] ?? false)) {
                $failed++;

                continue;
            }

            $changes = ['last_synced_at' => now(), 'sync_mode' => 'api'];
            if (! empty($info['expires_at'])) {
                $changes['registry_expires_at'] = $info['expires_at'];
            }
            if (array_key_exists('locked', $info) && $info['locked'] !== null) {
                $changes['lock'] = (bool) $info['locked'];
            }
            if (! empty($info['nameservers'])) {
                $changes['nameservers'] = $info['nameservers'];
            }
            $domain->forceFill($changes)->save();
            $updated++;
        }

        DB::table('provider_accounts')->where('id', $account->id)->update(['last_synced_at' => now()]);

        return ['ok' => true, 'domains' => $domains->count(), 'updated' => $updated, 'failed' => $failed];
    }
}
