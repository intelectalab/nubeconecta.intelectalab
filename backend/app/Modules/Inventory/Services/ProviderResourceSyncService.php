<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\HostingAccountLister;
use App\Modules\Inventory\Contracts\ServerLister;
use App\Modules\Inventory\Models\Resource;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Sincroniza el inventario externo (tabla `resources`) desde el proveedor, en
 * solo lectura (historia 547): cuentas de hosting (WHM/cPanel) y servidores
 * (Contabo). La conciliación es idempotente por la clave única
 * (organization_id, provider_account_id, type, external_id) y respeta el
 * aislamiento por organización (scope global de Resource + provider_account_id,
 * que ya es propio de la organización).
 *
 * Antes de llamar al conector consulta capabilities(); si no soporta el listado,
 * crea una tarea asistida (TaskService, source_type = 'sync') en vez de llamar.
 * Nunca marca algo como "no encontrado" por un fallo de red: solo concilia los
 * ausentes cuando el listado del proveedor fue exitoso.
 */
final class ProviderResourceSyncService
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{ok: bool, kind?: string, created?: int, updated?: int, not_found?: int, total?: int, assisted?: bool, assisted_task_id?: string, error?: string}
     */
    public function syncHosting(string $providerAccountId, string $label, HostingAccountLister $connector): array
    {
        if (! in_array('list_accounts', $connector->capabilities(), true)) {
            return $this->assistedTask($providerAccountId, $label, 'las cuentas de hosting', "Importar cuentas de hosting de {$label}");
        }

        $result = $connector->listAccountsResult();
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'No se pudo listar las cuentas de hosting.'];
        }

        $items = [];
        foreach ((array) ($result['accounts'] ?? []) as $acct) {
            $user = trim((string) ($acct['user'] ?? ''));
            if ($user === '') {
                continue;
            }
            $items[] = [
                'external_id' => $user,
                'name' => (string) ($acct['domain'] ?? $user),
                'status' => empty($acct['suspended']) ? 'active' : 'suspended',
                'specs' => array_filter([
                    'plan' => $acct['plan'] ?? null,
                    'ip' => $acct['ip'] ?? null,
                    'email' => $acct['email'] ?? null,
                    'disk_used' => $acct['diskused'] ?? null,
                    'disk_limit' => $acct['disklimit'] ?? null,
                    'owner' => $acct['owner'] ?? null,
                ], static fn ($v) => $v !== null && $v !== ''),
            ];
        }

        $counts = $this->reconcile($providerAccountId, 'hosting_account', $items);
        $this->audit->record('resource.synced', 'provider_account', $providerAccountId, null, null, ['type' => 'hosting_account'] + $counts);

        return ['ok' => true, 'kind' => 'hosting_account'] + $counts;
    }

    /**
     * @return array{ok: bool, kind?: string, created?: int, updated?: int, not_found?: int, total?: int, assisted?: bool, assisted_task_id?: string, error?: string}
     */
    public function syncServers(string $providerAccountId, string $label, ServerLister $connector): array
    {
        if (! in_array('list_instances', $connector->capabilities(), true)) {
            return $this->assistedTask($providerAccountId, $label, 'los servidores', "Importar servidores de {$label}");
        }

        $result = $connector->listInstances();
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'No se pudo listar los servidores.'];
        }

        $items = [];
        foreach ((array) ($result['instances'] ?? []) as $inst) {
            $extId = trim((string) ($inst['instanceId'] ?? ''));
            if ($extId === '') {
                continue;
            }
            $ip = data_get($inst, 'ipConfig.v4.ip');
            $items[] = [
                'external_id' => $extId,
                'name' => (string) ($inst['displayName'] ?? $inst['name'] ?? $extId),
                'status' => $this->serverStatus((string) ($inst['status'] ?? '')),
                'specs' => array_filter([
                    'region' => $inst['region'] ?? null,
                    'product' => $inst['productId'] ?? null,
                    'cpu' => $inst['cpuCores'] ?? null,
                    'ram_mb' => $inst['ramMb'] ?? null,
                    'disk_mb' => $inst['diskMb'] ?? null,
                    'os' => $inst['osType'] ?? null,
                    'ipv4' => is_string($ip) && $ip !== '' ? $ip : null,
                ], static fn ($v) => $v !== null && $v !== ''),
            ];
        }

        $counts = $this->reconcile($providerAccountId, 'server', $items);
        $this->audit->record('resource.synced', 'provider_account', $providerAccountId, null, null, ['type' => 'server'] + $counts);

        return ['ok' => true, 'kind' => 'server'] + $counts;
    }

    /**
     * Crea o actualiza los recursos y marca como `not_found` los que el proveedor
     * ya no reporta (solo los que venían de API; nunca toca los manuales).
     *
     * @param  list<array{external_id: string, name: string, status: string, specs: array<string, mixed>}>  $items
     * @return array{created: int, updated: int, not_found: int, total: int}
     */
    private function reconcile(string $providerAccountId, string $type, array $items): array
    {
        $seen = [];
        $created = $updated = 0;

        foreach ($items as $item) {
            $ext = (string) $item['external_id'];
            if ($ext === '') {
                continue;
            }
            $seen[] = $ext;

            $resource = Resource::query()
                ->where('provider_account_id', $providerAccountId)
                ->where('type', $type)
                ->where('external_id', $ext)
                ->first();
            $existed = $resource !== null;
            if (! $existed) {
                $resource = new Resource(['type' => $type, 'provider_account_id' => $providerAccountId, 'external_id' => $ext]);
            }
            $resource->fill(['name' => $item['name'], 'specs' => $item['specs'], 'sync_mode' => 'api']);
            $resource->forceFill(['status' => $item['status'], 'last_synced_at' => now(), 'not_found_at' => null]);
            $resource->save();
            $existed ? $updated++ : $created++;
        }

        $notFound = 0;
        $stale = Resource::query()
            ->where('provider_account_id', $providerAccountId)
            ->where('type', $type)
            ->where('sync_mode', 'api')
            ->where('status', '!=', 'not_found')
            ->when($seen !== [], static fn ($q) => $q->whereNotIn('external_id', $seen))
            ->get();
        foreach ($stale as $resource) {
            $resource->forceFill(['status' => 'not_found', 'not_found_at' => now()])->save();
            $notFound++;
        }

        return ['created' => $created, 'updated' => $updated, 'not_found' => $notFound, 'total' => count($seen)];
    }

    /** @return array{ok: bool, assisted: bool, assisted_task_id: string} */
    private function assistedTask(string $providerAccountId, string $label, string $what, string $title): array
    {
        $task = $this->tasks->create([
            'title' => $title,
            'description' => "El conector de «{$label}» no soporta el listado automático. Importe {$what} y concílielo a mano.",
            'priority' => 'medium',
        ]);
        DB::table('tasks')->where('id', $task->id)->update(['source_type' => 'sync', 'source_id' => $providerAccountId]);

        return ['ok' => true, 'assisted' => true, 'assisted_task_id' => (string) $task->id];
    }

    /** Normaliza el estado del proveedor al enum de `resources`. */
    private function serverStatus(string $status): string
    {
        return match (strtolower($status)) {
            'stopped' => 'stopped',
            'uninstalled', 'cancelled', 'terminated' => 'terminated',
            default => 'active',
        };
    }
}
