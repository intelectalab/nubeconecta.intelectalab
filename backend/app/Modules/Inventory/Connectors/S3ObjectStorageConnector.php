<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ObjectStorageGateway;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Conector de almacenamiento de objetos S3-compatible (historia 526, §29): sirve
 * a AWS S3, Backblaze B2 (endpoint S3) y Wasabi. Firma Signature Version 4 (REST,
 * con x-amz-content-sha256). Credenciales (access key / application key) SOLO
 * desde la Bóveda de la cuenta de la organización; nunca .env, nunca en logs.
 *
 * Lista y crea buckets, crea claves limitadas a un bucket (RN-INV-016, por la
 * API nativa de B2) y mide el uso de un bucket (RN-INV-017, agregado de
 * ListObjectsV2). Nunca lanza.
 */
final class S3ObjectStorageConnector implements ObjectStorageGateway
{
    private const SERVICE = 's3';

    /** sha256 del cuerpo vacío (peticiones GET/sin cuerpo). */
    private const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    /** @param array<string, mixed> $config endpoint, region, access_key_id, secret_access_key, verify_tls, timeout */
    public function __construct(private readonly array $config) {}

    public function isConfigured(): bool
    {
        return $this->str('access_key_id') !== '' && $this->str('secret_access_key') !== ''
            && $this->str('region') !== '' && $this->str('endpoint') !== '';
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }
        $caps = [self::CAP_LIST, self::CAP_CREATE, self::CAP_USAGE];
        // La clave limitada a un bucket solo está implementada para Backblaze B2 (API nativa).
        if ($this->isBackblaze()) {
            $caps[] = self::CAP_CREATE_KEY;
        }

        return $caps;
    }

    /**
     * @return array{ok: bool, buckets?: list<array<string, mixed>>, error?: string}
     */
    public function listBuckets(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de almacenamiento de objetos no está configurado.'];
        }
        $r = $this->send('GET', '/');
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo listar los buckets.'];
        }
        $buckets = [];
        foreach ($this->items(data_get($r['data'] ?? [], 'Buckets')) as $bucket) {
            $name = $this->scalar(data_get($bucket, 'Name'));
            if ($name !== '') {
                $buckets[] = ['external_id' => $name, 'name' => $name, 'region' => $this->str('region') ?: null];
            }
        }

        return ['ok' => true, 'buckets' => $buckets];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, external_id?: string, error?: string}
     */
    public function createBucket(string $name, array $options = []): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de almacenamiento de objetos no está configurado.'];
        }
        $name = trim($name);
        if ($name === '') {
            return ['ok' => false, 'error' => 'Falta el nombre del bucket.'];
        }
        // Fuera de us-east-1, S3 exige declarar la región del bucket en el cuerpo.
        $region = $this->str('region');
        $body = ($region !== '' && $region !== 'us-east-1')
            ? "<CreateBucketConfiguration><LocationConstraint>{$region}</LocationConstraint></CreateBucketConfiguration>"
            : '';

        $r = $this->send('PUT', '/'.$name, $body);
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'El proveedor rechazó la creación del bucket.'];
        }

        return ['ok' => true, 'external_id' => $name];
    }

    /**
     * Crea una clave limitada a un bucket. Implementado para Backblaze B2 por su
     * API nativa (b2_authorize_account → b2_list_buckets → b2_create_key); en B2 la
     * clave maestra no sirve para la API S3, por eso se entrega una clave propia del
     * bucket (RN-INV-016). Para otros proveedores aún no está (capacidad no anunciada).
     *
     * @return array{ok: bool, key_id?: string, secret?: string, error?: string}
     */
    public function createScopedKey(string $bucket, string $label): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de almacenamiento de objetos no está configurado.'];
        }
        if (! $this->isBackblaze()) {
            return ['ok' => false, 'error' => 'storage_scoped_key_pending'];
        }
        try {
            $auth = $this->b2Authorize();
            if ($auth === null) {
                return ['ok' => false, 'error' => 'No se pudo autenticar con Backblaze B2.'];
            }
            $bucketId = $this->b2BucketId($auth, $bucket);
            if ($bucketId === null) {
                return ['ok' => false, 'error' => 'No se encontró el bucket en Backblaze B2.'];
            }
            $response = $this->b2Request($auth['apiUrl'].'/b2api/v2/b2_create_key', $auth['token'], [
                'accountId' => $auth['accountId'],
                'capabilities' => ['listBuckets', 'listFiles', 'readFiles', 'writeFiles', 'deleteFiles'],
                'keyName' => $this->b2KeyName($label),
                'bucketId' => $bucketId,
            ]);
            $json = $response->json();
            if (! $response->successful() || ! is_array($json) || ($json['applicationKey'] ?? '') === '') {
                return ['ok' => false, 'error' => $this->b2Error($response->status(), $json)];
            }

            return ['ok' => true, 'key_id' => (string) ($json['applicationKeyId'] ?? ''), 'secret' => (string) $json['applicationKey']];
        } catch (Throwable $e) {
            Log::warning('object_storage.b2_key_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo crear la clave en Backblaze B2.'];
        }
    }

    /** @return array{ok: bool, used_bytes?: int, object_count?: int, error?: string} */
    public function bucketUsage(string $bucket): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de almacenamiento de objetos no está configurado.'];
        }
        $bucket = trim($bucket);
        if ($bucket === '') {
            return ['ok' => false, 'error' => 'Falta el nombre del bucket.'];
        }
        $used = 0;
        $count = 0;
        $token = null;
        // Agregado por ListObjectsV2 paginado (any S3-compatible); tope defensivo de páginas.
        for ($page = 1; $page <= 1000; $page++) {
            $query = ['list-type' => '2', 'max-keys' => '1000'];
            if (is_string($token) && $token !== '') {
                $query['continuation-token'] = $token;
            }
            $r = $this->send('GET', '/'.$bucket, '', $query);
            if (! ($r['ok'] ?? false)) {
                return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo leer el uso del bucket.'];
            }
            foreach ($this->listOf(data_get($r['data'] ?? [], 'Contents')) as $object) {
                $used += (int) $this->scalar(data_get($object, 'Size'));
                $count++;
            }
            $truncated = filter_var($this->scalar(data_get($r['data'] ?? [], 'IsTruncated')), FILTER_VALIDATE_BOOLEAN);
            $token = $this->scalar(data_get($r['data'] ?? [], 'NextContinuationToken'));
            if (! $truncated || $token === '') {
                break;
            }
        }

        return ['ok' => true, 'used_bytes' => $used, 'object_count' => $count];
    }

    private function isBackblaze(): bool
    {
        return str_contains(strtolower((string) parse_url($this->str('endpoint'), PHP_URL_HOST)), 'backblazeb2.com');
    }

    /**
     * Autentica en la API nativa de Backblaze B2 (keyID:applicationKey = las mismas
     * credenciales S3). La clave nunca se registra.
     *
     * @return array{token: string, apiUrl: string, accountId: string}|null
     */
    private function b2Authorize(): ?array
    {
        $response = $this->http()
            ->withBasicAuth($this->str('access_key_id'), $this->str('secret_access_key'))
            ->get('https://api.backblazeb2.com/b2api/v2/b2_authorize_account');
        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || ($json['authorizationToken'] ?? '') === '') {
            return null;
        }

        return [
            'token' => (string) $json['authorizationToken'],
            'apiUrl' => rtrim((string) ($json['apiUrl'] ?? ''), '/'),
            'accountId' => (string) ($json['accountId'] ?? ''),
        ];
    }

    /** @param array{token: string, apiUrl: string, accountId: string} $auth */
    private function b2BucketId(array $auth, string $bucket): ?string
    {
        $response = $this->b2Request($auth['apiUrl'].'/b2api/v2/b2_list_buckets', $auth['token'], [
            'accountId' => $auth['accountId'],
            'bucketName' => $bucket,
        ]);
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            return null;
        }
        $id = data_get($json, 'buckets.0.bucketId');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** @param array<string, mixed> $body */
    private function b2Request(string $url, string $token, array $body): \Illuminate\Http\Client\Response
    {
        return $this->http()->withHeaders(['Authorization' => $token])->asJson()->post($url, $body);
    }

    /** Nombre de clave válido en B2 (alfanumérico y guiones, máx. 100). */
    private function b2KeyName(string $label): string
    {
        $name = (string) preg_replace('/[^A-Za-z0-9-]/', '-', $label);

        return substr(trim($name, '-') ?: 'hub-key', 0, 100);
    }

    private function b2Error(int $status, mixed $json): string
    {
        $message = is_array($json) ? trim((string) ($json['message'] ?? '')) : '';

        return 'Backblaze B2 respondió HTTP '.$status.($message !== '' ? ": {$message}" : '.');
    }

    /**
     * Petición firmada SigV4 (servicio s3). Nunca lanza.
     *
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    private function send(string $method, string $path, string $body = '', array $query = []): array
    {
        try {
            $endpoint = rtrim($this->str('endpoint'), '/');
            $host = (string) parse_url($endpoint, PHP_URL_HOST);
            $amzDate = gmdate('Ymd\THis\Z');
            $payloadHash = $body === '' ? self::EMPTY_SHA256 : hash('sha256', $body);
            $canonicalQuery = $this->canonicalQuery($query);
            $headers = $this->sign($method, $path, $canonicalQuery, $host, $payloadHash, $amzDate);

            $request = $this->http()->withHeaders($headers);
            $url = $endpoint.$path.($canonicalQuery !== '' ? '?'.$canonicalQuery : '');
            $response = match (strtoupper($method)) {
                'PUT' => $request->withBody($body, 'application/xml')->put($url),
                default => $request->get($url),
            };

            $data = $this->parseXml($response->body());
            if (! $response->successful()) {
                return ['ok' => false, 'error' => $this->xmlError($response->status(), $data)];
            }

            // Una respuesta sin cuerpo (p. ej. PUT bucket) es válida.
            return ['ok' => true, 'data' => $data ?? []];
        } catch (Throwable $e) {
            Log::warning('object_storage.request_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo conectar con el almacenamiento de objetos.'];
        }
    }

    /**
     * Firma SigV4 para S3 (headers host, x-amz-content-sha256, x-amz-date).
     *
     * @return array<string, string>
     */
    private function sign(string $method, string $path, string $canonicalQuery, string $host, string $payloadHash, string $amzDate): array
    {
        $dateStamp = substr($amzDate, 0, 8);
        $region = $this->str('region');

        $canonicalHeaders = "host:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = strtoupper($method)."\n{$path}\n{$canonicalQuery}\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";

        $scope = "{$dateStamp}/{$region}/".self::SERVICE.'/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n".hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$this->str('secret_access_key'), true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', self::SERVICE, $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authorization = 'AWS4-HMAC-SHA256 '
            ."Credential={$this->str('access_key_id')}/{$scope}, "
            ."SignedHeaders={$signedHeaders}, "
            ."Signature={$signature}";

        return ['X-Amz-Date' => $amzDate, 'X-Amz-Content-Sha256' => $payloadHash, 'Authorization' => $authorization];
    }

    /**
     * XML de S3 → arreglo. Quita el namespace por defecto. Null si no es XML válido.
     *
     * @return array<string, mixed>|null
     */
    private function parseXml(string $body): ?array
    {
        $body = trim($body);
        if ($body === '') {
            return null;
        }
        $clean = (string) preg_replace('/\sxmlns="[^"]*"/', '', $body, 1);
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($clean);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return null;
        }
        $decoded = json_decode((string) json_encode($xml), true);

        return is_array($decoded) ? $decoded : null;
    }

    /** @return list<mixed> */
    private function items(mixed $node): array
    {
        if (! is_array($node) || ! isset($node['Bucket'])) {
            return [];
        }

        return $this->listOf($node['Bucket']);
    }

    /**
     * Normaliza un nodo XML que puede venir como uno solo (assoc) o como lista.
     *
     * @return list<mixed>
     */
    private function listOf(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_is_list($value) ? $value : [$value];
    }

    /**
     * Cadena de consulta canónica SigV4: claves y valores codificados RFC3986 y
     * ordenados por clave. Vacía si no hay parámetros.
     *
     * @param  array<string, scalar>  $query
     */
    private function canonicalQuery(array $query): string
    {
        if ($query === []) {
            return '';
        }
        $pairs = [];
        foreach ($query as $key => $value) {
            $pairs[] = rawurlencode((string) $key).'='.rawurlencode((string) $value);
        }
        sort($pairs);

        return implode('&', $pairs);
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @param array<string, mixed>|null $data */
    private function xmlError(int $status, ?array $data): string
    {
        $code = $this->scalar(data_get($data ?? [], 'Code'));
        $message = $this->scalar(data_get($data ?? [], 'Message'));
        if ($code !== '') {
            return "El almacenamiento de objetos respondió {$code}".($message !== '' ? ": {$message}" : '.');
        }

        return "El almacenamiento de objetos respondió HTTP {$status}.";
    }

    private function http(): PendingRequest
    {
        return Http::withOptions(['verify' => filter_var($this->config['verify_tls'] ?? true, FILTER_VALIDATE_BOOLEAN)])
            ->timeout((int) ($this->config['timeout'] ?? 20));
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
