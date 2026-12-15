<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Providers\Models\ProviderAccount;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Sincronización periódica de dominios (solo lectura contra el registrador):
 * refresca vencimiento, bloqueo y nameservers de los dominios locales de cada
 * cuenta de registrador con conector por API activo. No modifica nada en el registrador.
 */
final class SyncDomains implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{accounts: int, domains: int, updated: int, failed: int} */
    public function handle(RegistrarSyncService $sync, CurrentOrganization $org): array
    {
        $totals = ['accounts' => 0, 'domains' => 0, 'updated' => 0, 'failed' => 0];

        $accounts = ProviderAccount::withoutGlobalScopes()
            ->where('connector_enabled', true)
            ->where('status', 'active')
            ->whereIn('connector', RegistrarConnectorFactory::SUPPORTED)
            ->orderBy('id')
            ->get();

        foreach ($accounts as $account) {
            try {
                // En jobs no hay organización fijada: sync() consulta con scope de organización.
                $org->set((string) $account->organization_id);
                $result = $sync->sync($account);
                if (! ($result['ok'] ?? false)) {
                    continue;
                }
                $totals['accounts']++;
                $totals['domains'] += (int) ($result['domains'] ?? 0);
                $totals['updated'] += (int) ($result['updated'] ?? 0);
                $totals['failed'] += (int) ($result['failed'] ?? 0);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $totals;
    }
}
