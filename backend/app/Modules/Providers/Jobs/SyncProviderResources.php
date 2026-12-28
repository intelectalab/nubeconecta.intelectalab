<?php

declare(strict_types=1);

namespace App\Modules\Providers\Jobs;

use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Providers\Services\ProviderIntegrationManager;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Sincronización periódica del inventario de infraestructura (solo lectura contra el
 * proveedor): refresca `resources` (cuentas de hosting, servidores, buckets) de cada
 * cuenta de proveedor con conector de recursos activo. No modifica nada en el proveedor;
 * si un conector no soporta el listado, el servicio deja una tarea asistida (falla cerrada).
 * Los dominios se excluyen: tienen su propio job (SyncDomains).
 */
final class SyncProviderResources implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{accounts: int, created: int, updated: int, not_found: int, failed: int} */
    public function handle(ProviderIntegrationManager $integrations, CurrentOrganization $org): array
    {
        $totals = ['accounts' => 0, 'created' => 0, 'updated' => 0, 'not_found' => 0, 'failed' => 0];

        $accounts = ProviderAccount::withoutGlobalScopes()
            ->where('connector_enabled', true)
            ->where('status', 'active')
            ->whereIn('connector', ProviderIntegrationManager::RESOURCE_CONNECTORS)
            ->orderBy('id')
            ->get();

        foreach ($accounts as $account) {
            try {
                // En jobs no hay organización fijada: la conciliación de `resources` usa el
                // scope de organización, así que se fija la de la cuenta antes de sincronizar.
                $org->set((string) $account->organization_id);
                $result = $integrations->sync($account);
                if (! ($result['ok'] ?? false)) {
                    $totals['failed']++;

                    continue;
                }
                $totals['accounts']++;
                $totals['created'] += (int) ($result['created'] ?? 0);
                $totals['updated'] += (int) ($result['updated'] ?? 0);
                $totals['not_found'] += (int) ($result['not_found'] ?? 0);
            } catch (\Throwable $e) {
                $totals['failed']++;
                report($e);
            }
        }

        return $totals;
    }
}
