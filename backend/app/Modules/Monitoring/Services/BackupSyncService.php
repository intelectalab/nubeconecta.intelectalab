<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Services;

use App\Modules\Monitoring\Contracts\BackupToolGateways;
use App\Modules\Monitoring\Models\BackupPolicy;
use App\Modules\Monitoring\Models\BackupRun;
use App\Modules\Monitoring\Models\BackupToolAccount;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Lee por API los respaldos reales de la herramienta de cada nodo y los vuelca en
 * `backup_runs` (modo automático), y dispara respaldos bajo demanda. Toda operación
 * tiene alternativa manual: si la cuenta no tiene API habilitada o la herramienta no
 * soporta la operación, se abre una tarea asistida y nada se ejecuta a ciegas.
 */
final class BackupSyncService
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly AuditLogger $audit,
        private readonly BackupToolGateways $gateways,
        private readonly TaskService $tasks,
    ) {}

    /**
     * Sincroniza TODAS las cuentas de herramienta activas con API, de todas las
     * organizaciones (lo usa el job programado). Fija el contexto de organización
     * en cada una para que los respaldos queden con su `organization_id`.
     *
     * @return array{accounts: int, synced: int, created: int}
     */
    public function syncAll(): array
    {
        $totals = ['accounts' => 0, 'synced' => 0, 'created' => 0];

        BackupToolAccount::withoutGlobalScopes()
            ->where('api_enabled', true)->where('status', 'active')
            ->orderBy('id')
            ->chunkById(100, function (Collection $accounts) use (&$totals): void {
                foreach ($accounts as $account) {
                    try {
                        $this->organization->set($account->organization_id);
                        $r = $this->syncAccount($account);
                        $totals['accounts']++;
                        $totals['synced'] += $r['synced'];
                        $totals['created'] += $r['created'];
                    } catch (Throwable $e) {
                        report($e); // una cuenta con fallo no aborta el resto
                    }
                }
            });

        return $totals;
    }

    /**
     * Sincroniza una cuenta: por cada política activa del nodo, lee sus puntos de
     * restauración y los inserta/actualiza por (cuenta, external_id), idempotente.
     *
     * @return array{synced: int, created: int}
     */
    public function syncAccount(BackupToolAccount $account): array
    {
        $gateway = $this->gateways->forAccount($account);
        if ($gateway === null) {
            return ['synced' => 0, 'created' => 0]; // sin API: queda en modo manual
        }

        // `capabilities` es de solo lectura: refleja lo que la herramienta declara poder hacer.
        $caps = $gateway->capabilities();
        DB::table('backup_tool_accounts')->where('id', $account->id)->update(['capabilities' => json_encode(array_values($caps)), 'updated_at' => now()]);
        if (! in_array('list', $caps, true)) {
            return ['synced' => 0, 'created' => 0];
        }

        $ctx = $this->nodeContext($account->hosting_node_id);
        $synced = 0;
        $created = 0;

        foreach ($this->policiesForAccount($account, $ctx) as $policy) {
            $result = $gateway->listBackups($this->targetFor($policy, $ctx));
            if (($result['ok'] ?? false) !== true) {
                continue;
            }
            foreach ($result['backups'] ?? [] as $backup) {
                if (! isset($backup['external_id'], $backup['started_at'])) {
                    continue;
                }
                if ($this->upsertRun($account, $policy, $backup)) {
                    $created++;
                }
                $synced++;
            }
        }

        DB::table('backup_tool_accounts')->where('id', $account->id)->update(['last_synced_at' => now(), 'updated_at' => now()]);
        $this->recordSyncRun($account, $synced, $created);
        $this->audit->record('backup_tool_account.synced', 'backup_tool_account', $account->id, null, null, ['synced' => $synced, 'created' => $created]);

        return ['synced' => $synced, 'created' => $created];
    }

    /**
     * Dispara un respaldo de una política: por API si la herramienta del nodo lo
     * soporta (crea una corrida en curso), o abriendo una tarea asistida en Work.
     *
     * @return array{mode: 'api'|'assisted', run?: BackupRun, task_id?: string}
     */
    public function triggerForPolicy(BackupPolicy $policy): array
    {
        $account = $this->accountForPolicy($policy);
        $gateway = $account !== null ? $this->gateways->forAccount($account) : null;

        if ($account !== null && $gateway !== null && in_array('trigger', $gateway->capabilities(), true)) {
            $target = $this->targetFor($policy, $this->nodeContext($account->hosting_node_id));
            $res = $gateway->triggerBackup($target);
            if (($res['ok'] ?? false) === true && isset($res['external_id'])) {
                $run = $this->upsertRunModel($account, $policy, [
                    'external_id' => (string) $res['external_id'],
                    'status' => 'running',
                    'started_at' => $res['started_at'] ?? now()->toIso8601String(),
                    'finished_at' => null, 'size_bytes' => null, 'location' => null, 'error' => null,
                ]);
                $this->audit->record('backup_run.triggered', 'backup_run', $run->id, null, $run->attributesToArray(), ['policy' => $policy->id, 'mode' => 'api']);

                return ['mode' => 'api', 'run' => $run];
            }
        }

        // Alternativa manual: tarea asistida (regla 11). No se crea corrida (nada corrió aún).
        $serviceId = $policy->service_id;
        $customerId = $serviceId !== null ? (string) DB::table('services')->where('id', $serviceId)->value('customer_id') : null;
        $task = $this->tasks->create(array_filter([
            'title' => "Respaldar ahora · {$policy->name}",
            'description' => "Ejecuta un respaldo manual de «{$policy->name}» en el nodo y registra la corrida en Respaldos.",
            'priority' => 'high',
            'customer_id' => $customerId ?: null,
            'service_id' => $serviceId,
        ], static fn ($v) => $v !== null));
        $this->audit->record('backup_run.trigger_assisted', 'backup_policy', $policy->id, null, null, ['task_id' => $task->id]);

        return ['mode' => 'assisted', 'task_id' => (string) $task->id];
    }

    /** La cuenta de herramienta activa del nodo al que pertenece el recurso de la política. */
    public function accountForPolicy(BackupPolicy $policy): ?BackupToolAccount
    {
        $nodeId = DB::table('hosting_nodes')->where('resource_id', $policy->resource_id)->value('id')
            ?? DB::table('hosting_accounts')->where('resource_id', $policy->resource_id)->value('hosting_node_id');
        if ($nodeId === null) {
            return null;
        }

        return BackupToolAccount::query()->where('hosting_node_id', $nodeId)->where('status', 'active')->orderBy('created_at')->first();
    }

    /**
     * Políticas activas servidas por la cuenta: las de recursos que están en su nodo
     * (el recurso del propio nodo o el de una cuenta de hosting alojada en él).
     *
     * @param  array{node_resource_id: ?string, hostname: ?string, usernames: array<string,string>}  $ctx
     * @return Collection<int, BackupPolicy>
     */
    private function policiesForAccount(BackupToolAccount $account, array $ctx): Collection
    {
        $resourceIds = array_values(array_filter(array_merge(
            array_keys($ctx['usernames']),
            [$ctx['node_resource_id']],
        )));
        if ($resourceIds === []) {
            return collect();
        }

        return BackupPolicy::query()->where('is_active', true)->whereIn('resource_id', $resourceIds)->get();
    }

    /**
     * @return array{node_resource_id: ?string, hostname: ?string, usernames: array<string,string>}
     */
    private function nodeContext(string $hostingNodeId): array
    {
        $node = DB::table('hosting_nodes')->where('id', $hostingNodeId)->first(['resource_id', 'hostname']);
        /** @var array<string,string> $usernames resource_id => username */
        $usernames = DB::table('hosting_accounts')->where('hosting_node_id', $hostingNodeId)
            ->whereNotNull('resource_id')->pluck('username', 'resource_id')->all();

        return [
            'node_resource_id' => $node?->resource_id,
            'hostname' => $node?->hostname,
            'usernames' => $usernames,
        ];
    }

    /** @param array{node_resource_id: ?string, hostname: ?string, usernames: array<string,string>} $ctx */
    private function targetFor(BackupPolicy $policy, array $ctx): string
    {
        return $ctx['usernames'][$policy->resource_id] ?? $ctx['hostname'] ?? $policy->name;
    }

    /** Bitácora genérica de sincronización del conector (tabla compartida `sync_runs`). */
    private function recordSyncRun(BackupToolAccount $account, int $synced, int $created): void
    {
        DB::table('sync_runs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $account->organization_id,
            'provider_account_id' => $account->provider_account_id,
            'connector' => $account->tool,
            'kind' => 'backups',
            'status' => 'succeeded',
            'started_at' => now(),
            'finished_at' => now(),
            'records_read' => $synced,
            'records_created' => $created,
            'records_updated' => max(0, $synced - $created),
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $backup @return bool creada (true) o actualizada (false) */
    private function upsertRun(BackupToolAccount $account, BackupPolicy $policy, array $backup): bool
    {
        $existed = BackupRun::query()->where('backup_tool_account_id', $account->id)->where('external_id', $backup['external_id'])->exists();
        $this->upsertRunModel($account, $policy, $backup);

        return ! $existed;
    }

    /** @param array<string, mixed> $backup */
    private function upsertRunModel(BackupToolAccount $account, BackupPolicy $policy, array $backup): BackupRun
    {
        $run = BackupRun::query()->where('backup_tool_account_id', $account->id)->where('external_id', $backup['external_id'])->first() ?? new BackupRun;
        $status = in_array($backup['status'] ?? '', BackupRun::STATUSES, true) ? $backup['status'] : 'succeeded';
        $run->forceFill([
            'organization_id' => $account->organization_id,
            'backup_policy_id' => $policy->id,
            'backup_tool_account_id' => $account->id,
            'external_id' => (string) $backup['external_id'],
            'status' => $status,
            'started_at' => $backup['started_at'],
            'finished_at' => $backup['finished_at'] ?? null,
            'size_bytes' => $backup['size_bytes'] ?? null,
            'location' => $backup['location'] ?? null,
            'error' => $backup['error'] ?? null,
        ])->save();

        return $run;
    }
}
