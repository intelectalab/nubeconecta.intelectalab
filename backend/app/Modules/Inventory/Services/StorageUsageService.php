<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Connectors\S3ObjectStorageConnector;
use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Inventory\Models\ObjectStorageBucket;
use App\Modules\Inventory\Models\Resource;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Services\AlertService;
use App\Modules\Vault\Services\VaultService;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/**
 * Medidor de uso del almacenamiento de objetos (historia 526, RN-INV-017): por
 * cada cuenta de almacenamiento activa con API, lee el espacio y los objetos de
 * cada bucket (ListObjectsV2 agregado, solo lectura) y los vuelca en
 * object_storage_buckets. Si un bucket cruza inventory.storage.quota_alert_percent
 * de su cuota de plan, abre UNA alerta (dedup → idempotente) y, si está
 * configurado, una tarea comercial para ampliar o facturar el excedente; al bajar
 * del umbral la alerta se resuelve sola.
 *
 * La cuota vendida vive en el servicio (custom.storage_quota_gb), no en el
 * proveedor: por eso se empareja cada bucket con su servicio por
 * custom.storage_bucket. Sin cuota conocida no se alerta. Respeta el aislamiento
 * por organización. Nunca lanza por un bucket: un fallo de red no borra el dato
 * anterior ni abre falsas alertas (falla cerrada).
 */
class StorageUsageService
{
    public function __construct(
        private readonly CurrentOrganization $org,
        private readonly VaultService $vault,
        private readonly AlertService $alerts,
        private readonly TaskService $tasks,
    ) {}

    /** @return array{accounts: int, buckets: int, raised: int, resolved: int} */
    public function syncAll(): array
    {
        $counts = ['accounts' => 0, 'buckets' => 0, 'raised' => 0, 'resolved' => 0];

        foreach (DB::table('organizations')->whereNull('deleted_at')->pluck('id') as $orgId) {
            $this->org->set((string) $orgId);
            $settings = new SettingsReader($this->org); // instancia fresca: el memo no cruza organizaciones
            $alertPct = max(1, min(100, (int) $settings->get('inventory.storage.quota_alert_percent', 90)));
            $createTask = (bool) $settings->get('inventory.storage.alert_creates_task', true);

            $accounts = DB::table('provider_accounts')
                ->where('organization_id', $orgId)
                ->where('connector', 's3')
                ->where('status', 'active')
                ->whereNull('deleted_at')
                ->get(['id', 'label']);

            foreach ($accounts as $account) {
                $connector = $this->connectorFor((string) $account->id);
                if (! in_array(ObjectStorageGateway::CAP_USAGE, $connector->capabilities(), true)) {
                    continue; // sin medición automática: nada que leer (el inventario queda en modo manual)
                }
                $counts['accounts']++;
                $this->syncAccount((string) $orgId, (string) $account->id, $connector, $alertPct, $createTask, $counts);
            }
        }

        return $counts;
    }

    /**
     * @param  array{accounts: int, buckets: int, raised: int, resolved: int}  $counts
     */
    private function syncAccount(string $orgId, string $accountId, ObjectStorageGateway $connector, int $alertPct, bool $createTask, array &$counts): void
    {
        Resource::query()
            ->where('provider_account_id', $accountId)
            ->where('type', 'storage')
            ->where('status', 'active')
            ->where('sync_mode', 'api')
            ->orderBy('id')
            ->chunkById(100, function ($resources) use ($orgId, $connector, $alertPct, $createTask, &$counts): void {
                foreach ($resources as $resource) {
                    $this->syncBucket($orgId, $resource, $connector, $alertPct, $createTask, $counts);
                }
            });
    }

    /**
     * @param  array{accounts: int, buckets: int, raised: int, resolved: int}  $counts
     */
    private function syncBucket(string $orgId, Resource $resource, ObjectStorageGateway $connector, int $alertPct, bool $createTask, array &$counts): void
    {
        $ext = trim((string) $resource->external_id);
        if ($ext === '') {
            return;
        }
        $usage = $connector->bucketUsage($ext);
        if (! ($usage['ok'] ?? false)) {
            return; // falla cerrada: no se toca el dato anterior ni se alerta por un fallo de red
        }
        $counts['buckets']++;

        $detail = ObjectStorageBucket::query()->where('resource_id', $resource->id)->first()
            ?? new ObjectStorageBucket(['resource_id' => $resource->id, 'bucket_name' => $ext]);

        // La cuota vendida vive en el servicio emparejado por custom.storage_bucket.
        $service = DB::table('services')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereRaw("custom->>'storage_bucket' = ?", [$ext])
            ->first(['id', 'customer_id', 'custom']);
        $quotaBytes = $this->quotaBytes($service, $detail);

        $detail->forceFill([
            'used_bytes' => (int) ($usage['used_bytes'] ?? 0),
            'object_count' => (int) ($usage['object_count'] ?? 0),
            'usage_synced_at' => now(),
        ]);
        if ($quotaBytes !== null) {
            $detail->forceFill(['quota_bytes' => $quotaBytes]);
        }
        $detail->save();

        $this->evaluateQuota($resource, $detail, $quotaBytes, $service, $alertPct, $createTask, $counts);
    }

    /** Cuota en bytes: del servicio (storage_quota_gb) si existe, si no la ya guardada en el bucket. */
    private function quotaBytes(?object $service, ObjectStorageBucket $detail): ?int
    {
        if ($service !== null) {
            $custom = json_decode((string) ($service->custom ?? '{}'), true);
            $gb = is_array($custom) ? (int) ($custom['storage_quota_gb'] ?? 0) : 0;
            if ($gb > 0) {
                return $gb * 1024 * 1024 * 1024;
            }
        }
        $stored = (int) ($detail->quota_bytes ?? 0);

        return $stored > 0 ? $stored : null;
    }

    /**
     * @param  array{accounts: int, buckets: int, raised: int, resolved: int}  $counts
     */
    private function evaluateQuota(Resource $resource, ObjectStorageBucket $detail, ?int $quotaBytes, ?object $service, int $alertPct, bool $createTask, array &$counts): void
    {
        $dedupe = "storage:quota:{$resource->id}";

        if ($quotaBytes === null || $quotaBytes <= 0) {
            $this->resolveIfOpen($dedupe, $counts); // sin cuota conocida no se alerta
            return;
        }

        $percent = (int) floor($detail->used_bytes / $quotaBytes * 100);
        if ($percent < $alertPct) {
            $this->resolveIfOpen($dedupe, $counts);
            return;
        }

        $existing = Alert::query()->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->first();
        $customerId = $service !== null ? ($service->customer_id ?? null) : null;
        $alert = $this->alerts->raise([
            'type' => 'plan_limit',
            'severity' => $percent >= 100 ? 'high' : 'medium',
            'title' => "Bucket {$detail->bucket_name} al {$percent}% de su cuota",
            'dedupe_key' => $dedupe,
            'source_type' => 'object_storage_bucket',
            'source_id' => (string) $resource->id,
            'customer_id' => $customerId,
            'detail' => ['bucket' => $detail->bucket_name, 'used_bytes' => $detail->used_bytes, 'quota_bytes' => $quotaBytes, 'percent' => $percent, 'threshold' => $alertPct],
        ]);

        if ($existing === null) {
            $counts['raised']++;
            if ($createTask) {
                $this->createTask($detail, $alert, $service, $percent);
            }
        }
    }

    /**
     * @param  array{accounts: int, buckets: int, raised: int, resolved: int}  $counts
     */
    private function resolveIfOpen(string $dedupe, array &$counts): void
    {
        if (Alert::query()->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->exists()) {
            $this->alerts->autoResolve($dedupe);
            $counts['resolved']++;
        }
    }

    private function createTask(ObjectStorageBucket $detail, Alert $alert, ?object $service, int $percent): void
    {
        $data = [
            'title' => "Cuota del bucket {$detail->bucket_name} al {$percent}%",
            'description' => "El bucket «{$detail->bucket_name}» llegó al {$percent}% de su cuota. Ofrezca ampliar el plan al cliente o facture el excedente.",
            'priority' => $percent >= 100 ? 'high' : 'medium',
        ];
        if ($service !== null) {
            if (($service->customer_id ?? null) !== null) {
                $data['customer_id'] = (string) $service->customer_id;
            }
            $data['service_id'] = (string) $service->id;
        }
        $task = $this->tasks->create($data);
        DB::table('tasks')->where('id', $task->id)->update(['source_type' => 'alert', 'source_id' => $alert->id]);
        DB::table('alerts')->where('id', $alert->id)->update(['task_id' => $task->id]);
    }

    protected function connectorFor(string $providerAccountId): ObjectStorageGateway
    {
        $cfg = (array) config('hub.provisioning.storage.s3', []);
        $creds = $this->vault->connectorCredentials('provider_account', $providerAccountId) ?? [];

        return new S3ObjectStorageConnector(array_merge([
            'verify_tls' => $cfg['verify_tls'] ?? true,
            'timeout' => $cfg['timeout'] ?? 20,
        ], $creds));
    }
}
