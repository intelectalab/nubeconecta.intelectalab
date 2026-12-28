<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Support;

use App\Modules\Monitoring\Connectors\CpanelBackupConnector;
use App\Modules\Monitoring\Connectors\SimulatedBackupToolConnector;
use App\Modules\Monitoring\Contracts\BackupToolGateway;
use App\Modules\Monitoring\Contracts\BackupToolGateways;
use App\Modules\Monitoring\Models\BackupToolAccount;
use App\Modules\Providers\Contracts\OrgConnectorCredentials;

/**
 * Resuelve la pasarela de respaldos de una cuenta de herramienta según el driver
 * global `hub.provisioning.backup.driver`:
 *   - 'manual'    (por defecto): sin API; devuelve null → todo cae a tarea asistida.
 *   - 'simulated' (dev/pruebas): conector sandbox determinista, sin tocar nada real.
 *   - 'live'      (producción): conector real del nodo con credenciales de la Bóveda.
 * Devuelve null si la cuenta no tiene la API habilitada, está inactiva, no apunta a
 * una credencial o el conector de su herramienta aún no está disponible.
 */
final class ConfiguredBackupToolGateways implements BackupToolGateways
{
    public function __construct(private readonly OrgConnectorCredentials $credentials) {}

    public function forAccount(BackupToolAccount $account): ?BackupToolGateway
    {
        if (! $account->api_enabled || $account->status !== 'active') {
            return null;
        }

        return match ((string) config('hub.provisioning.backup.driver', 'manual')) {
            'simulated' => new SimulatedBackupToolConnector((int) config('hub.provisioning.backup.simulate_points', 7)),
            'live' => $this->liveConnector($account),
            default => null,
        };
    }

    private function liveConnector(BackupToolAccount $account): ?BackupToolGateway
    {
        if ($account->provider_account_id === null) {
            return null;
        }
        $creds = $this->credentials->forProviderAccount((string) $account->provider_account_id);
        if ($creds === null) {
            return null;
        }
        $cfg = (array) config('hub.provisioning.backup', []);
        $base = ['verify_tls' => $cfg['verify_tls'] ?? true, 'timeout' => $cfg['timeout'] ?? 20, 'allow_trigger' => $cfg['allow_trigger'] ?? false];

        return match ($account->tool) {
            'cpanel_backup' => new CpanelBackupConnector(array_merge($base, $creds)),
            // 'jetbackup' => new JetBackupConnector(array_merge($base, $creds)), // pendiente de confirmar la API del nodo
            default => null,
        };
    }
}
