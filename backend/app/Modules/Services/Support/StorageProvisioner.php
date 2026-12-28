<?php

declare(strict_types=1);

namespace App\Modules\Services\Support;

use App\Modules\Catalog\Models\StoragePlanSpec;
use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Contracts\ServiceProvisioner;
use App\Modules\Services\Models\Service;
use App\Modules\Vault\Services\VaultService;
use App\Modules\Work\Services\TaskService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Aprovisiona un servicio de plan de almacenamiento de objetos (historia 526,
 * RN-INV-016): crea el bucket en la cuenta de reventa de la organización y, si el
 * conector lo admite, una clave LIMITADA a ese bucket que se guarda cifrada en la
 * Bóveda (dueño = el servicio) y viaja al cliente solo por un enlace de un uso.
 * Nunca se entrega la clave maestra.
 *
 * Degrada con alternativa manual (RN-INV-016): sin cuenta propia o sin la
 * capacidad de crear buckets → tarea/aviso manual, no se llama al proveedor; con
 * bucket creado pero sin capacidad de crear clave → tarea asistida para emitirla.
 * Idempotente por service.custom.storage_bucket. Nunca lanza.
 */
final class StorageProvisioner implements ServiceProvisioner
{
    private const CONNECTOR = 's3';

    public function __construct(
        private readonly OrgConnectorGateways $gateways,
        private readonly VaultService $vault,
        private readonly TaskService $tasks,
    ) {}

    public function provision(Service $service): array
    {
        try {
            return $this->run($service);
        } catch (Throwable $e) {
            Log::error('storage.provision_failed', ['service_id' => $service->id, 'exception' => $e::class]);

            return $this->failed('Error inesperado al crear el almacenamiento; revise el registro del sistema.');
        }
    }

    /** @return array{status: 'succeeded'|'failed', connector: ?string, external_id: ?string, message: string} */
    private function run(Service $service): array
    {
        $custom = (array) $service->custom;

        // Idempotencia: si ya se creó el bucket para este servicio, no se crea otro.
        $existing = trim((string) ($custom['storage_bucket'] ?? ''));
        if ($existing !== '') {
            return $this->ok($existing, "El bucket {$existing} ya existía para este servicio.");
        }

        $gateway = $this->gateways->objectStorageForOrg((string) $service->organization_id);
        if ($gateway === null) {
            return $this->manual('La organización no tiene una cuenta de almacenamiento de objetos propia configurada: aprovisionamiento manual, el personal crea el bucket.');
        }

        $spec = $service->product_id === null ? null : StoragePlanSpec::query()->where('product_id', $service->product_id)->first();
        if ($spec === null) {
            return $this->failed('El producto no tiene una ficha de plan de almacenamiento.');
        }

        $caps = $gateway->capabilities();
        if (! in_array(ObjectStorageGateway::CAP_CREATE, $caps, true)) {
            return $this->manual('El conector no admite crear buckets: aprovisionamiento manual, el personal crea el bucket y la clave.');
        }

        $bucket = 'nc-'.substr((string) $service->id, 0, 8).'-'.Str::lower(Str::random(6));
        $created = $gateway->createBucket($bucket, array_filter(['immutable_days' => $spec->immutable_days]));
        if (! ($created['ok'] ?? false) || trim((string) ($created['external_id'] ?? '')) === '') {
            return $this->failed('El proveedor rechazó la creación del bucket: '.($created['error'] ?? 'error desconocido'));
        }
        $bucketExtId = (string) $created['external_id'];

        // Clave limitada al bucket → Bóveda + enlace de un uso (RN-INV-016).
        $vaultSecretId = null;
        $keyDelivered = false;
        if (in_array(ObjectStorageGateway::CAP_CREATE_KEY, $caps, true)) {
            $key = $gateway->createScopedKey($bucketExtId, 'svc-'.substr((string) $service->id, 0, 8));
            if ($key['ok'] ?? false) {
                $secret = $this->vault->create([
                    'kind' => 'cloud',
                    'name' => 'Clave almacenamiento '.$bucketExtId,
                    'owner_type' => 'service',
                    'owner_id' => $service->id,
                    'customer_id' => $service->customer_id,
                    'username' => $key['key_id'] ?? null,
                    'metadata' => ['provider' => self::CONNECTOR, 'bucket' => $bucketExtId, 'key_id' => $key['key_id'] ?? null],
                ], (string) $key['secret']);
                $vaultSecretId = $secret->id;
                $this->vault->createOneTimeLink([
                    'purpose' => 'credential_delivery',
                    'secret_id' => $secret->id,
                    'expires_at' => now()->addHours((int) config('hub.provisioning.storage.key_link_ttl_hours', 72))->toDateTimeString(),
                    'max_views' => 1,
                ]);
                $keyDelivered = true;
            }
        }

        $service->forceFill(['custom' => array_merge($custom, [
            'storage_bucket' => $bucketExtId,
            'storage_provider' => self::CONNECTOR,
            'storage_vault_secret_id' => $vaultSecretId,
            'storage_quota_gb' => $spec->quota_gb,
        ])])->save();

        if (! $keyDelivered) {
            // Bucket creado pero la clave no se pudo emitir automáticamente: tarea asistida (RN-INV-016).
            $this->tasks->create([
                'title' => "Emitir clave de almacenamiento para {$bucketExtId}",
                'description' => "Cree una clave LIMITADA al bucket {$bucketExtId} en el proveedor, guárdela en la Bóveda (dueño = este servicio) y entréguela al cliente por un enlace de un uso. Nunca entregue la clave maestra.",
                'priority' => 'high',
            ]);

            return $this->ok($bucketExtId, "Bucket {$bucketExtId} creado; la clave de acceso se emitirá y entregará por tarea asistida.");
        }

        return $this->ok($bucketExtId, "Bucket {$bucketExtId} creado y clave limitada guardada en la Bóveda; se entrega al cliente por enlace de un uso.");
    }

    /** @return array{status: 'succeeded', connector: null, external_id: null, message: string} */
    private function manual(string $message): array
    {
        return ['status' => 'succeeded', 'connector' => null, 'external_id' => null, 'message' => $message];
    }

    /** @return array{status: 'succeeded', connector: string, external_id: ?string, message: string} */
    private function ok(?string $externalId, string $message): array
    {
        return ['status' => 'succeeded', 'connector' => self::CONNECTOR, 'external_id' => $externalId, 'message' => $message];
    }

    /** @return array{status: 'failed', connector: string, external_id: null, message: string} */
    private function failed(string $message): array
    {
        return ['status' => 'failed', 'connector' => self::CONNECTOR, 'external_id' => null, 'message' => $message];
    }
}
