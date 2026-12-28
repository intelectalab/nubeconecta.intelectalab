<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\ServerLister;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * API de DigitalOcean v2 (historias 523/§29): token personal (PAT) con
 * "Authorization: Bearer" sobre https://api.digitalocean.com. Credenciales solo
 * desde la Bóveda de la cuenta de la organización (nunca .env, nunca en logs ni
 * en `raw`/`error`). De SOLO LECTURA salvo `createDroplet`, que es una COMPRA
 * REAL: en desarrollo y pruebas, solo con `Http::fake`.
 *
 * Implementa {@see ServerLister} para el auto-sync de inventario (547): adapta
 * los droplets a la MISMA forma que consume ProviderResourceSyncService (claves
 * de Contabo: instanceId, displayName, status, region, productId, cpuCores,
 * ramMb, diskMb, osType, ipConfig.v4.ip), de modo que la conciliación no cambia.
 * Nunca lanza: ante no configurado, red caída o forma inesperada devuelve
 * `ok=false` y el llamador cae a la alternativa manual.
 */
final class DigitalOceanConnector implements ServerLister
{
    /** @param array<string, mixed> $config hub.provisioning.vps.digitalocean + token de la Bóveda */
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('hub.provisioning.vps.digitalocean', []));
    }

    public function isConfigured(): bool
    {
        return $this->str('token') !== '';
    }

    /** @return list<string> */
    public function capabilities(): array
    {
        return $this->isConfigured() ? ['create', 'status', 'list_instances'] : [];
    }

    /**
     * Prueba de conexión de solo lectura: lista una página mínima de droplets
     * (confirma el token y el acceso, sin crear ni comprar nada).
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: ?int, error?: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Falta el token del conector de DigitalOcean.'];
        }
        $r = $this->call('GET', '/v2/droplets', ['per_page' => 1]);
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo conectar con DigitalOcean.'];
        }
        $total = data_get($r['raw'] ?? [], 'meta.total');

        return ['ok' => true, 'capabilities' => $this->capabilities(), 'count' => is_numeric($total) ? (int) $total : null];
    }

    /**
     * Lista todos los droplets visibles (solo lectura), paginando /v2/droplets, y
     * los adapta a la forma del sincronizador de inventario. No crea ni modifica.
     *
     * @return array{ok: bool, instances?: list<array<string, mixed>>, error?: string}
     */
    public function listInstances(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de DigitalOcean no está configurado.'];
        }
        $instances = [];
        $query = ['per_page' => 200, 'page' => 1];
        for ($page = 1; $page <= 100; $page++) {
            $query['page'] = $page;
            $r = $this->call('GET', '/v2/droplets', $query);
            if (! ($r['ok'] ?? false)) {
                return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo listar los droplets.'];
            }
            $droplets = data_get($r['raw'] ?? [], 'droplets');
            $droplets = is_array($droplets) ? $droplets : [];
            foreach ($droplets as $droplet) {
                if (is_array($droplet)) {
                    $instances[] = $this->mapDroplet($droplet);
                }
            }
            // Sin página siguiente en los enlaces → fin (defensa: también corta si vino incompleta).
            if (data_get($r['raw'] ?? [], 'links.pages.next') === null || count($droplets) < 200) {
                break;
            }
        }

        return ['ok' => true, 'instances' => $instances];
    }

    /**
     * COMPRA REAL: crea un droplet. La clave root se inyecta por cloud-init
     * (`user_data`), ya que la API no acepta contraseña en claro directamente.
     *
     * @param  array{name: string, region: string, size: string, image: string, user_data?: string}  $params
     * @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string}
     */
    public function createDroplet(array $params): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de DigitalOcean no está configurado.'];
        }
        $body = array_filter([
            'name' => $params['name'] ?? '',
            'region' => $params['region'] ?? '',
            'size' => $params['size'] ?? '',
            'image' => $params['image'] ?? '',
            'user_data' => $params['user_data'] ?? null,
        ], static fn ($v) => $v !== null && $v !== '');

        $r = $this->call('POST', '/v2/droplets', $body);
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'DigitalOcean rechazó la creación del droplet.'];
        }
        $id = data_get($r['raw'] ?? [], 'droplet.id');
        if ($id === null || (string) $id === '') {
            return ['ok' => false, 'error' => 'DigitalOcean no devolvió el identificador del droplet.'];
        }

        return ['ok' => true, 'external_id' => (string) $id, 'raw' => $r['raw'] ?? []];
    }

    /**
     * Consulta un droplet (solo lectura). Devuelve el estado CRUDO de DigitalOcean
     * (new | active | off | archive) y su IPv4 pública.
     *
     * @return array{ok: bool, status?: string, ipv4?: ?string, error?: string}
     */
    public function getDroplet(string $dropletId): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'El conector de DigitalOcean no está configurado.'];
        }
        $r = $this->call('GET', '/v2/droplets/'.rawurlencode($dropletId));
        if (! ($r['ok'] ?? false)) {
            return ['ok' => false, 'error' => $r['error'] ?? 'No se pudo consultar el droplet.'];
        }

        return ['ok' => true, 'status' => (string) data_get($r['raw'] ?? [], 'droplet.status', ''), 'ipv4' => $this->publicIpv4((array) data_get($r['raw'] ?? [], 'droplet', []))];
    }

    /**
     * Adapta un droplet de DigitalOcean a la forma de instancia que consume
     * ProviderResourceSyncService (claves de Contabo). El estado se normaliza al
     * vocabulario de `serverStatus()`: off→stopped, archive→terminated, resto→active.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function mapDroplet(array $d): array
    {
        $status = strtolower((string) ($d['status'] ?? ''));
        $disk = $d['disk'] ?? null; // GB en DigitalOcean → MB para la forma común.

        return [
            'instanceId' => (string) ($d['id'] ?? ''),
            'displayName' => (string) ($d['name'] ?? ($d['id'] ?? '')),
            'status' => match ($status) {
                'off' => 'stopped',
                'archive' => 'terminated',
                default => 'active',
            },
            'region' => data_get($d, 'region.slug'),
            'productId' => $d['size_slug'] ?? null,
            'cpuCores' => $d['vcpus'] ?? null,
            'ramMb' => $d['memory'] ?? null,
            'diskMb' => is_numeric($disk) ? (int) $disk * 1024 : null,
            'osType' => trim((string) (data_get($d, 'image.distribution', '').' '.data_get($d, 'image.name', ''))) ?: data_get($d, 'image.slug'),
            'ipConfig' => ['v4' => ['ip' => $this->publicIpv4($d)]],
        ];
    }

    /** @param array<string, mixed> $droplet */
    private function publicIpv4(array $droplet): ?string
    {
        foreach ((array) data_get($droplet, 'networks.v4', []) as $net) {
            if (is_array($net) && ($net['type'] ?? '') === 'public' && ($net['ip_address'] ?? '') !== '') {
                return (string) $net['ip_address'];
            }
        }

        return null;
    }

    /**
     * Llamada HTTP a prueba de fallos: nunca lanza. Devuelve ok + raw o ok=false + error.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, raw?: array<string, mixed>, error?: string}
     */
    private function call(string $method, string $path, array $payload = []): array
    {
        try {
            $request = $this->http();
            $url = rtrim($this->str('api_url') !== '' ? $this->str('api_url') : 'https://api.digitalocean.com', '/').$path;
            $response = strtoupper($method) === 'GET'
                ? $request->get($url, $payload)
                : $request->asJson()->post($url, $payload);
            $json = $response->json();
            if (! $response->successful() || ! is_array($json)) {
                return ['ok' => false, 'error' => $this->httpError($response->status(), $json)];
            }

            return ['ok' => true, 'raw' => $json];
        } catch (Throwable $e) {
            Log::warning('digitalocean.request_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'No se pudo conectar con DigitalOcean.'];
        }
    }

    private function http(): PendingRequest
    {
        return Http::withOptions(['verify' => filter_var($this->config['verify_tls'] ?? true, FILTER_VALIDATE_BOOLEAN)])
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 20))
            ->withToken($this->str('token'));
    }

    private function httpError(int $status, mixed $json): string
    {
        if ($status === 401 || $status === 403) {
            return 'DigitalOcean rechazó el token (HTTP '.$status.').';
        }
        if ($status === 422) {
            return 'DigitalOcean rechazó la solicitud (HTTP 422): '.trim((string) (is_array($json) ? ($json['message'] ?? '') : '')).'.';
        }
        $detail = is_array($json) ? trim((string) ($json['message'] ?? '')) : '';

        return "DigitalOcean respondió HTTP {$status}".($detail !== '' ? ": {$detail}" : '.');
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
