<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Contracts;

/**
 * Almacenamiento de objetos S3-compatible (AWS S3, Backblaze B2, Wasabi...),
 * historia 526 / §29. Como los demás conectores, NINGUNA operación lanza por
 * fallos de red o de la API: devuelven `ok=false`. Antes de llamar, el caso de
 * uso consulta capabilities(); sin la capacidad degrada a tarea asistida
 * (RN-INV-016). Crear un bucket o una clave es una acción REAL: en desarrollo y
 * pruebas, solo conectores simulados o `Http::fake`.
 */
interface ObjectStorageGateway
{
    public const CAP_LIST = 'storage.buckets.list';

    public const CAP_CREATE = 'storage.buckets.create';

    public const CAP_CREATE_KEY = 'storage.buckets.create_key';

    public const CAP_USAGE = 'storage.buckets.usage';

    /** @return list<string> */
    public function capabilities(): array;

    /**
     * Lista los buckets visibles (solo lectura).
     *
     * @return array{ok: bool, buckets?: list<array{external_id: string, name: string, region?: ?string, used_bytes?: ?int, object_count?: ?int}>, error?: string}
     */
    public function listBuckets(): array;

    /**
     * Crea un bucket (acción REAL).
     *
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, external_id?: string, error?: string}
     */
    public function createBucket(string $name, array $options = []): array;

    /**
     * Crea una clave de acceso limitada a un bucket (acción REAL). La clave
     * secreta solo viaja en la respuesta; nunca se registra (RN-INV-016).
     *
     * @return array{ok: bool, key_id?: string, secret?: string, error?: string}
     */
    public function createScopedKey(string $bucket, string $label): array;

    /**
     * Lee el espacio y los objetos de un bucket (solo lectura, RN-INV-017).
     *
     * @return array{ok: bool, used_bytes?: int, object_count?: int, error?: string}
     */
    public function bucketUsage(string $bucket): array;
}
