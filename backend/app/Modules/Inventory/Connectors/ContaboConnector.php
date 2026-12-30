<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerLister;
use App\Modules\Inventory\Contracts\VpsGateway;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * API de Contabo: token OAuth2 (password grant en Keycloak) y luego
 * /v1/compute/instances con "Authorization: Bearer" y "x-request-id". Las
 * credenciales solo viven en config/env y nunca se registran ni se devuelven
 * en `raw`/`error`. El token se guarda solo en memoria de esta instancia.
 */
final class ContaboConnector implements VpsGateway, ServerLister
{
    private ?string $token = null;

    /** @return list<string> */
    public function capabilities(): array
    {
        return ['create', 'status', 'secret', 'list_instances'];
    }

    /** @param array<string, mixed> $config hub.provisioning.vps.contabo */
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('hub.provisioning.vps.contabo', []));
    }

    public function isConfigured(): bool
    {
        foreach (['client_id', 'client_secret', 'api_user', 'api_password'] as $key) {
            if ($this->str($key) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Prueba de conexión de solo lectura: autentica y lista instancias (confirma
     * credenciales válidas y acceso a la API, sin comprar ni crear nada).
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: ?int, error?: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector (client_id, client_secret, api_user, api_password).'];
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return ['ok' => false, 'error' => 'No se pudo autenticar con Contabo.'];
            }
            $response = $this->http($token)->get($this->apiUrl('/v1/compute/instances'), ['size' => 1, 'page' => 1]);
            $json = $response->json();
            if (! $response->successful() || ! is_array($json)) {
                return ['ok' => false, 'error' => $this->httpError($response->status(), $json)];
            }
            $data = data_get($json, 'data');

            return [
                'ok' => true,
                'capabilities' => $this->capabilities(),
                'count' => is_array($data) ? count($data) : null,
            ];
        } catch (Throwable $e) {
            Log::warning('contabo.test_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo conectar con Contabo.'];
        }
    }

    public function createInstance(array $params): array
    {
        if (! $this->isConfigured()) {
            return $this->fail('El conector de VPS (Contabo) no está configurado.');
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return $this->fail('No se pudo autenticar con Contabo.');
            }
            $body = array_filter([
                'imageId' => $params['imageId'], 'productId' => $params['productId'],
                'region' => $params['region'], 'period' => (int) $params['period'],
                'displayName' => $params['displayName'], 'defaultUser' => $params['defaultUser'] ?? null,
                'sshKeys' => $params['sshKeys'] ?? null, 'rootPassword' => $params['rootPassword'] ?? null,
            ], fn ($v) => $v !== null && $v !== [] && $v !== '');
            $response = $this->http($token)->asJson()->post($this->apiUrl('/v1/compute/instances'), $body);
            $json = $response->json();
            if (! $response->successful() || ! is_array($json)) {
                return $this->fail($this->httpError($response->status(), $json), is_array($json) ? $json : null);
            }
            $id = data_get($json, 'data.0.instanceId');
            if ($id === null || (string) $id === '') {
                return $this->fail('Contabo no devolvió el identificador de la instancia.', $json);
            }

            return ['ok' => true, 'external_id' => (string) $id, 'raw' => $json];
        } catch (Throwable $e) {
            Log::warning('contabo.create_failed', ['exception' => $e::class]);

            return $this->fail('No se pudo conectar con Contabo.');
        }
    }

    public function getInstance(string $instanceId): array
    {
        if (! $this->isConfigured()) {
            return $this->fail('El conector de VPS (Contabo) no está configurado.');
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return $this->fail('No se pudo autenticar con Contabo.');
            }
            $response = $this->http($token)->get($this->apiUrl('/v1/compute/instances/'.rawurlencode($instanceId)));
            $json = $response->json();
            if (! $response->successful() || ! is_array($json)) {
                return $this->fail($this->httpError($response->status(), $json), is_array($json) ? $json : null);
            }
            $ip = data_get($json, 'data.0.ipConfig.v4.ip');

            return [
                'ok' => true,
                'status' => (string) data_get($json, 'data.0.status', ''),
                'ipv4' => is_string($ip) && $ip !== '' ? $ip : null,
                'raw' => $json,
            ];
        } catch (Throwable $e) {
            Log::warning('contabo.get_failed', ['exception' => $e::class]);

            return $this->fail('No se pudo conectar con Contabo.');
        }
    }

    /**
     * Lista todas las instancias de cómputo visibles (solo lectura), paginando
     * /v1/compute/instances. Usada por la sincronización de inventario (547). No
     * crea ni modifica nada. Devuelve ok/error explícitos y nunca lanza.
     *
     * @return array{ok: bool, instances?: list<array<string, mixed>>, error?: string}
     */
    public function listInstances(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de VPS (Contabo) no está configurado.'];
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return ['ok' => false, 'error' => 'No se pudo autenticar con Contabo.'];
            }
            $size = 100;
            $instances = [];
            for ($page = 1; $page <= 100; $page++) {
                $response = $this->http($token)->get($this->apiUrl('/v1/compute/instances'), ['size' => $size, 'page' => $page]);
                $json = $response->json();
                if (! $response->successful() || ! is_array($json)) {
                    return ['ok' => false, 'error' => $this->httpError($response->status(), $json)];
                }
                $data = data_get($json, 'data');
                $data = is_array($data) ? $data : [];
                foreach ($data as $row) {
                    if (is_array($row)) {
                        $instances[] = $row;
                    }
                }
                if (count($data) < $size) {
                    break;
                }
            }

            return ['ok' => true, 'instances' => $instances];
        } catch (Throwable $e) {
            Log::warning('contabo.list_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo conectar con Contabo.'];
        }
    }

    /**
     * Lista las imágenes de SO estándar de Contabo (solo lectura; para mostrarlas al comprar).
     * Pagina /v1/compute/images y devuelve id (imageId) + label (nombre). Nunca lanza.
     *
     * @return array{ok: bool, images?: list<array{id: string, label: string}>, error?: string}
     */
    public function listImages(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de VPS (Contabo) no está configurado.'];
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return ['ok' => false, 'error' => 'No se pudo autenticar con Contabo.'];
            }
            $size = 100;
            $images = [];
            for ($page = 1; $page <= 50; $page++) {
                $response = $this->http($token)->get($this->apiUrl('/v1/compute/images'), ['standardImage' => 'true', 'size' => $size, 'page' => $page]);
                $json = $response->json();
                if (! $response->successful() || ! is_array($json)) {
                    return ['ok' => false, 'error' => $this->httpError($response->status(), $json)];
                }
                $data = data_get($json, 'data');
                $data = is_array($data) ? $data : [];
                foreach ($data as $row) {
                    $id = is_array($row) ? data_get($row, 'imageId') : null;
                    $name = is_array($row) ? data_get($row, 'name') : null;
                    if (is_string($id) && $id !== '') {
                        $images[] = ['id' => $id, 'label' => is_string($name) && $name !== '' ? $name : $id];
                    }
                }
                if (count($data) < $size) {
                    break;
                }
            }

            return ['ok' => true, 'images' => $images];
        } catch (Throwable $e) {
            Log::warning('contabo.images_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo conectar con Contabo.'];
        }
    }

    public function createSecret(string $name, string $type, string $value): array
    {
        if (! $this->isConfigured()) {
            return $this->fail('El conector de VPS (Contabo) no está configurado.');
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return $this->fail('No se pudo autenticar con Contabo.');
            }
            // El `value` nunca se registra ni se devuelve en raw/error.
            $response = $this->http($token)->asJson()->post($this->apiUrl('/v1/secrets'), [
                'name' => $name, 'type' => $type, 'value' => $value,
            ]);
            $json = $response->json();
            if (! $response->successful() || ! is_array($json)) {
                return $this->fail($this->httpError($response->status(), $json), is_array($json) ? $this->scrub($json) : null);
            }
            $id = data_get($json, 'data.0.secretId');
            if (! is_numeric($id)) {
                return $this->fail('Contabo no devolvió el identificador del secreto.', $this->scrub($json));
            }

            return ['ok' => true, 'secret_id' => (int) $id, 'raw' => $this->scrub($json)];
        } catch (Throwable $e) {
            Log::warning('contabo.secret_failed', ['exception' => $e::class]);

            return $this->fail('No se pudo conectar con Contabo.');
        }
    }

    /** Quita cualquier `value` del cuerpo de la respuesta antes de guardarlo en raw (defensa en profundidad). */
    private function scrub(array $json): array
    {
        if (isset($json['data']) && is_array($json['data'])) {
            foreach ($json['data'] as $i => $row) {
                if (is_array($row)) {
                    unset($json['data'][$i]['value']);
                }
            }
        }

        return $json;
    }

    private function token(): ?string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        try {
            $response = $this->base()->asForm()->post($this->str('token_url'), [
                'grant_type' => 'password', 'client_id' => $this->str('client_id'), 'client_secret' => $this->str('client_secret'),
                'username' => $this->str('api_user'), 'password' => $this->str('api_password'),
            ]);
            $token = $response->successful() ? (string) $response->json('access_token', '') : '';
            if ($token === '') {
                Log::warning('contabo.token_failed', ['status' => $response->status()]);

                return null;
            }

            return $this->token = $token;
        } catch (Throwable $e) {
            Log::warning('contabo.token_failed', ['exception' => $e::class]);

            return null;
        }
    }

    private function base(): PendingRequest
    {
        return Http::withOptions(['verify' => filter_var($this->config['verify_tls'] ?? true, FILTER_VALIDATE_BOOLEAN)])
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 20));
    }

    private function http(string $token): PendingRequest
    {
        return $this->base()->withToken($token)->withHeaders(['x-request-id' => (string) Str::uuid()]);
    }

    private function apiUrl(string $path): string
    {
        return rtrim($this->str('api_url') !== '' ? $this->str('api_url') : 'https://api.contabo.com', '/').$path;
    }

    private function httpError(int $status, mixed $json): string
    {
        if ($status === 402) {
            return 'Contabo requiere un pago o un servicio pagado para completar esta operación (HTTP 402).';
        }
        $detail = is_array($json) ? trim((string) ($json['message'] ?? $json['error_description'] ?? '')) : '';

        return "Contabo respondió HTTP {$status}".($detail !== '' ? ": {$detail}" : '.');
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return array{ok: false, error: string, raw?: array<string, mixed>}
     */
    private function fail(string $error, ?array $raw = null): array
    {
        return $raw === null ? ['ok' => false, 'error' => $error] : ['ok' => false, 'error' => $error, 'raw' => $raw];
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
