<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Inventory\Models\ObjectStorageBucket;
use App\Modules\Inventory\Models\Resource;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Sincroniza el inventario de buckets de almacenamiento de objetos (historia 526,
 * §29) en solo lectura: concilia resources(type='storage') idempotente por id
 * externo y mantiene el detalle en object_storage_buckets. Respeta el aislamiento
 * por organización (scope global + provider_account_id propio de la organización).
 *
 * Antes de llamar consulta capabilities(); sin el listado crea una tarea asistida.
 * Nunca marca algo como "no encontrado" por un fallo de red: solo concilia los
 * ausentes cuando el listado del proveedor fue exitoso.
 */
final class ObjectStorageSyncService
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{ok: bool, created?: int, updated?: int, not_found?: int, total?: int, assisted?: bool, assisted_task_id?: string, error?: string}
     */
    public function sync(string $providerAccountId, string $label, ObjectStorageGateway $connector): array
    {
        if (! in_array(ObjectStorageGateway::CAP_LIST, $connector->capabilities(), true)) {
            $task = $this->tasks->create([
                'title' => "Importar buckets de {$label}",
                'description' => "El conector de «{$label}» no soporta el listado automático. Importe los buckets y concílielos a mano.",
                'priority' => 'medium',
            ]);
            DB::table('tasks')->where('id', $task->id)->update(['source_type' => 'sync', 'source_id' => $providerAccountId]);

            return ['ok' => true, 'assisted' => true, 'assisted_task_id' => (string) $task->id];
        }

        $result = $connector->listBuckets();
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'No se pudo listar los buckets.'];
        }

        $seen = [];
        $created = $updated = 0;
        foreach ((array) ($result['buckets'] ?? []) as $bucket) {
            $ext = trim((string) ($bucket['external_id'] ?? ''));
            if ($ext === '') {
                continue;
            }
            $seen[] = $ext;

            $resource = Resource::query()
                ->where('provider_account_id', $providerAccountId)
                ->where('type', 'storage')
                ->where('external_id', $ext)
                ->first();
            $existed = $resource !== null;
            if (! $existed) {
                $resource = new Resource(['type' => 'storage', 'provider_account_id' => $providerAccountId, 'external_id' => $ext]);
            }
            $resource->fill(['name' => (string) ($bucket['name'] ?? $ext), 'sync_mode' => 'api']);
            $resource->forceFill(['status' => 'active', 'last_synced_at' => now(), 'not_found_at' => null]);
            $resource->save();
            $existed ? $updated++ : $created++;

            $detail = ObjectStorageBucket::query()->where('resource_id', $resource->id)->first()
                ?? new ObjectStorageBucket(['resource_id' => $resource->id]);
            $detail->fill(array_filter([
                'bucket_name' => (string) ($bucket['name'] ?? $ext),
                'region' => $bucket['region'] ?? null,
            ], static fn ($v) => $v !== null));
            // El uso llega con SyncStorageUsage (RN-INV-017); aquí solo el inventario.
            if (isset($bucket['used_bytes'])) {
                $detail->forceFill(['used_bytes' => (int) $bucket['used_bytes'], 'usage_synced_at' => now()]);
            }
            if (isset($bucket['object_count'])) {
                $detail->forceFill(['object_count' => (int) $bucket['object_count']]);
            }
            $detail->save();
        }

        $notFound = 0;
        $stale = Resource::query()
            ->where('provider_account_id', $providerAccountId)
            ->where('type', 'storage')
            ->where('sync_mode', 'api')
            ->where('status', '!=', 'not_found')
            ->when($seen !== [], static fn ($q) => $q->whereNotIn('external_id', $seen))
            ->get();
        foreach ($stale as $resource) {
            $resource->forceFill(['status' => 'not_found', 'not_found_at' => now()])->save();
            $notFound++;
        }

        $counts = ['created' => $created, 'updated' => $updated, 'not_found' => $notFound, 'total' => count($seen)];
        $this->audit->record('object_storage.synced', 'provider_account', $providerAccountId, null, null, $counts);

        return ['ok' => true] + $counts;
    }
}
