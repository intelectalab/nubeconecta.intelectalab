<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerLister;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * API de AWS EC2 v2 (historia 525, §29): Query API firmada con Signature
 * Version 4 sobre https://ec2.{region}.amazonaws.com. Credenciales (access key)
 * SOLO desde la Bóveda de la cuenta de la organización (nunca .env, nunca en
 * logs ni en `error`). De SOLO LECTURA salvo `runInstance`, que es una COMPRA
 * REAL: en desarrollo y pruebas, solo con `Http::fake`.
 *
 * Implementa {@see ServerLister} para el auto-sync (547): adapta las instancias
 * a la MISMA forma que consume ProviderResourceSyncService (claves de Contabo),
 * de modo que la conciliación no cambia. EC2 responde XML; se parsea de forma
 * defensiva. Nunca lanza: ante no configurado, red caída o error de la API
 * devuelve `ok=false` y el llamador cae a la alternativa manual.
 */
final class AwsEc2Connector implements ServerLister
{
    private const API_VERSION = '2016-11-15';

    private const SERVICE = 'ec2';

    /** @param array<string, mixed> $config hub.provisioning.vps.aws + access_key_id/secret_access_key/region de la Bóveda */
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('hub.provisioning.vps.aws', []));
    }

    public function isConfigured(): bool
    {
        return $this->str('access_key_id') !== '' && $this->str('secret_access_key') !== '' && $this->region() !== '';
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        return $this->isConfigured() ? ['create', 'status', 'list_instances'] : [];
    }

    /**
     * Prueba de conexión de solo lectura: describe una página mínima de instancias.
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: ?int, error?: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector de AWS (access_key_id, secret_access_key, region).'];
        }
        $r = $this->call('DescribeInstances', ['MaxResults' => 5]);
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo conectar con AWS EC2.'];
        }

        return ['ok' => true, 'capabilities' => $this->capabilities(), 'count' => count($this->instancesFrom($r['data'] ?? []))];
    }

    /**
     * Lista todas las instancias EC2 visibles (solo lectura), paginando con
     * nextToken, y las adapta a la forma del sincronizador de inventario.
     *
     * @return array{ok: bool, instances?: list<array<string, mixed>>, error?: string}
     */
    public function listInstances(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de AWS EC2 no está configurado.'];
        }
        $instances = [];
        $token = null;
        for ($page = 1; $page <= 100; $page++) {
            $params = ['MaxResults' => 1000];
            if ($token !== null && $token !== '') {
                $params['NextToken'] = $token;
            }
            $r = $this->call('DescribeInstances', $params);
            if (! ($r['ok'] ?? false)) {
                return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo listar las instancias EC2.'];
            }
            foreach ($this->instancesFrom($r['data'] ?? []) as $inst) {
                $instances[] = $this->mapInstance($inst);
            }
            $token = $this->scalar(data_get($r['data'] ?? [], 'nextToken'));
            if ($token === '') {
                break;
            }
        }

        return ['ok' => true, 'instances' => $instances];
    }

    /**
     * COMPRA REAL: lanza una instancia (RunInstances). La clave root se inyecta
     * por cloud-init (`user_data`, base64), como en DigitalOcean.
     *
     * @param  array{image: string, type: string, name?: string, user_data?: string, key_name?: string}  $params
     * @return array{ok: bool, external_id?: string, error?: string}
     */
    public function runInstance(array $params): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de AWS EC2 no está configurado.'];
        }
        $query = array_filter([
            'ImageId' => $params['image'] ?? '',
            'InstanceType' => $params['type'] ?? '',
            'MinCount' => 1,
            'MaxCount' => 1,
            'KeyName' => $params['key_name'] ?? null,
            'UserData' => isset($params['user_data']) && $params['user_data'] !== '' ? base64_encode((string) $params['user_data']) : null,
            // Etiqueta Name en la creación (ResourceType=instance).
            'TagSpecification.1.ResourceType' => isset($params['name']) && $params['name'] !== '' ? 'instance' : null,
            'TagSpecification.1.Tag.1.Key' => isset($params['name']) && $params['name'] !== '' ? 'Name' : null,
            'TagSpecification.1.Tag.1.Value' => $params['name'] ?? null,
        ], static fn ($v) => $v !== null && $v !== '');

        $r = $this->call('RunInstances', $query);
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'AWS EC2 rechazó la creación de la instancia.'];
        }
        $id = $this->scalar(data_get($this->items(data_get($r['data'] ?? [], 'instancesSet'))[0] ?? [], 'instanceId'));
        if ($id === '') {
            return ['ok' => false, 'error' => 'AWS EC2 no devolvió el identificador de la instancia.'];
        }

        return ['ok' => true, 'external_id' => $id];
    }

    /**
     * Consulta una instancia (solo lectura). Devuelve el estado CRUDO de EC2
     * (pending | running | stopping | stopped | shutting-down | terminated) e IPv4.
     *
     * @return array{ok: bool, status?: string, ipv4?: ?string, error?: string}
     */
    public function describeInstance(string $instanceId): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de AWS EC2 no está configurado.'];
        }
        $r = $this->call('DescribeInstances', ['InstanceId.1' => $instanceId]);
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo consultar la instancia EC2.'];
        }
        $inst = $this->instancesFrom($r['data'] ?? [])[0] ?? null;
        if ($inst === null) {
            return ['ok' => false, 'error' => 'La instancia no existe o no es visible con estas credenciales.'];
        }
        $ip = $this->scalar(data_get($inst, 'ipAddress'));

        return ['ok' => true, 'status' => $this->scalar(data_get($inst, 'instanceState.name')), 'ipv4' => $ip !== '' ? $ip : null];
    }

    /**
     * Todas las instancias de todas las reservas de una respuesta DescribeInstances.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function instancesFrom(array $data): array
    {
        $out = [];
        foreach ($this->items(data_get($data, 'reservationSet')) as $reservation) {
            foreach ($this->items(data_get($reservation, 'instancesSet')) as $inst) {
                if (is_array($inst)) {
                    $out[] = $inst;
                }
            }
        }

        return $out;
    }

    /**
     * Adapta una instancia EC2 a la forma de instancia que consume
     * ProviderResourceSyncService. Estado normalizado al vocabulario de
     * `serverStatus()`: stopped/stopping→stopped, terminated/shutting-down→terminated,
     * resto→active. EC2 no expone CPU/RAM/disco en DescribeInstances (solo el tipo).
     *
     * @param  array<string, mixed>  $i
     * @return array<string, mixed>
     */
    private function mapInstance(array $i): array
    {
        $state = strtolower($this->scalar(data_get($i, 'instanceState.name')));
        $name = '';
        foreach ($this->items(data_get($i, 'tagSet')) as $tag) {
            if (strtolower($this->scalar(data_get($tag, 'key'))) === 'name') {
                $name = $this->scalar(data_get($tag, 'value'));
            }
        }
        $ip = $this->scalar(data_get($i, 'ipAddress')) ?: $this->scalar(data_get($i, 'privateIpAddress'));
        $id = $this->scalar(data_get($i, 'instanceId'));

        return [
            'instanceId' => $id,
            'displayName' => $name !== '' ? $name : $id,
            'status' => match ($state) {
                'stopped', 'stopping' => 'stopped',
                'terminated', 'shutting-down' => 'terminated',
                default => 'active',
            },
            'region' => $this->scalar(data_get($i, 'placement.availabilityZone')) ?: $this->region(),
            'productId' => $this->scalar(data_get($i, 'instanceType')) ?: null,
            'osType' => $this->scalar(data_get($i, 'platformDetails')) ?: ($this->scalar(data_get($i, 'imageId')) ?: null),
            'ipConfig' => ['v4' => ['ip' => $ip !== '' ? $ip : null]],
        ];
    }

    /**
     * Llamada firmada (SigV4) al Query API de EC2, a prueba de fallos: nunca lanza.
     *
     * @param  array<string, mixed>  $params
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    private function call(string $action, array $params): array
    {
        try {
            $body = http_build_query(['Action' => $action, 'Version' => self::API_VERSION] + $params, '', '&', PHP_QUERY_RFC3986);
            $endpoint = $this->endpoint();
            $host = (string) parse_url($endpoint, PHP_URL_HOST);
            $amzDate = gmdate('Ymd\THis\Z');
            $headers = $this->sign('POST', $endpoint, $host, $body, $amzDate);

            $response = $this->http()
                ->withHeaders($headers)
                ->withBody($body, 'application/x-www-form-urlencoded; charset=utf-8')
                ->post($endpoint);

            $data = $this->parseXml($response->body());
            if (! $response->successful()) {
                return ['ok' => false, 'error' => $this->xmlError($response->status(), $data)];
            }
            if ($data === null) {
                return ['ok' => false, 'error' => 'AWS EC2 devolvió una respuesta ilegible.'];
            }

            return ['ok' => true, 'data' => $data];
        } catch (Throwable $e) {
            Log::warning('aws_ec2.request_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo conectar con AWS EC2.'];
        }
    }

    /**
     * Firma AWS Signature Version 4 (payload firmado, headers content-type/host/
     * x-amz-date, + x-amz-security-token con credenciales temporales). La clave
     * secreta nunca se registra. Devuelve los headers a enviar (sin content-type,
     * que lo pone withBody con el mismo valor firmado).
     *
     * @return array<string, string>
     */
    private function sign(string $method, string $endpoint, string $host, string $body, string $amzDate): array
    {
        $dateStamp = substr($amzDate, 0, 8);
        $region = $this->region();
        $contentType = 'application/x-www-form-urlencoded; charset=utf-8';
        $token = $this->str('session_token');

        $canonicalHeaders = "content-type:{$contentType}\nhost:{$host}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'content-type;host;x-amz-date';
        if ($token !== '') {
            $canonicalHeaders .= "x-amz-security-token:{$token}\n";
            $signedHeaders .= ';x-amz-security-token';
        }

        $path = (string) (parse_url($endpoint, PHP_URL_PATH) ?: '/');
        $payloadHash = hash('sha256', $body);
        $canonicalRequest = "{$method}\n{$path}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";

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

        $headers = ['X-Amz-Date' => $amzDate, 'Authorization' => $authorization];
        if ($token !== '') {
            $headers['X-Amz-Security-Token'] = $token;
        }

        return $headers;
    }

    /**
     * XML de EC2 → arreglo. Quita el namespace por defecto para que las claves
     * queden por nombre local. Devuelve null si no es XML válido.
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

    /**
     * Normaliza un nodo "set" de EC2 (con 'item' único o lista) a una lista.
     *
     * @return list<mixed>
     */
    private function items(mixed $node): array
    {
        if (! is_array($node) || ! isset($node['item'])) {
            return [];
        }
        $item = $node['item'];

        return array_is_list($item) ? $item : [$item];
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @param array<string, mixed>|null $data */
    private function xmlError(int $status, ?array $data): string
    {
        $code = $this->scalar(data_get($data ?? [], 'Errors.Error.Code') ?: data_get($data ?? [], 'Error.Code'));
        $message = $this->scalar(data_get($data ?? [], 'Errors.Error.Message') ?: data_get($data ?? [], 'Error.Message'));
        if ($code !== '') {
            return "AWS EC2 respondió {$code}".($message !== '' ? ": {$message}" : '.');
        }

        return "AWS EC2 respondió HTTP {$status}.";
    }

    private function http(): PendingRequest
    {
        return Http::withOptions(['verify' => filter_var($this->config['verify_tls'] ?? true, FILTER_VALIDATE_BOOLEAN)])
            ->timeout((int) ($this->config['timeout'] ?? 20));
    }

    private function endpoint(): string
    {
        $override = $this->str('endpoint');
        if ($override !== '') {
            return rtrim($override, '/');
        }

        return 'https://ec2.'.$this->region().'.amazonaws.com';
    }

    private function region(): string
    {
        return $this->str('region');
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
