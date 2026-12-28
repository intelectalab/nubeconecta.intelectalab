<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Connectors;

use App\Modules\Inventory\Contracts\HostingAccountLister;
use App\Modules\Inventory\Contracts\WhmGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * WHM API 1 (https://HOST:2087/json-api/<fn>?api.version=1) con cabecera
 * "Authorization: whm USER:TOKEN". Éxito = metadata.result == 1; el motivo del
 * error viene en metadata.reason. El token solo vive en config/env y nunca se
 * registra ni se devuelve en `raw`/`error`.
 */
final class WhmConnector implements WhmGateway, HostingAccountLister
{
    /** @return list<string> */
    public function capabilities(): array
    {
        return ['create', 'suspend', 'unsuspend', 'change_package', 'terminate', 'summary', 'create_user_session', 'list_accounts'];
    }

    /** @param array<string, mixed> $config hub.provisioning.hosting.whm */
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('hub.provisioning.hosting.whm', []));
    }

    public function isConfigured(): bool
    {
        return $this->str('host') !== '' && $this->str('username') !== '' && $this->str('token') !== '';
    }

    /**
     * Prueba de conexión de solo lectura: lista las cuentas que ve el usuario
     * (confirma host, usuario y token válidos sin tocar nada). Funciona con token
     * de root o de revendedor —a diferencia de `version`, que el reseller no
     * siempre puede leer— y de paso devuelve cuántas cuentas hay.
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: ?int, error?: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector (host, usuario o token).'];
        }
        $result = $this->call('listaccts', ['want' => 'user']);
        $accts = data_get($result['raw'] ?? [], 'data.acct');

        return [
            'ok' => $result['ok'],
            'capabilities' => $this->capabilities(),
            'count' => $result['ok'] && is_array($accts) ? count($accts) : null,
            'error' => $result['ok'] ? null : ($result['error'] ?? null),
        ];
    }

    /**
     * Lista las cuentas con resultado explícito (ok/error), para que la
     * sincronización distinga "sin cuentas" de "fallo del proveedor" y nunca
     * marque todo como no encontrado por un error de red.
     *
     * @return array{ok: bool, accounts?: list<array<string, mixed>>, error?: string}
     */
    public function listAccountsResult(): array
    {
        $result = $this->call('listaccts', []);
        if (! $result['ok']) {
            return ['ok' => false, 'error' => $result['error'] ?? 'No se pudo listar las cuentas de WHM.'];
        }
        $accts = data_get($result['raw'] ?? [], 'data.acct');

        return ['ok' => true, 'accounts' => is_array($accts) ? array_values($accts) : []];
    }

    public function createAccount(array $params): array
    {
        $query = [
            'username' => $params['username'], 'domain' => $params['domain'], 'plan' => $params['plan'],
            'password' => $params['password'], 'contactemail' => $params['contactemail'] ?? '',
        ];
        $result = $this->call('createacct', array_filter($query, fn ($v) => $v !== ''));
        if ($result['ok']) {
            $result['external_id'] = (string) $params['username'];
            unset($result['raw']['data']['pass'], $result['raw']['data']['password']);
        }

        return $result;
    }

    public function suspendAccount(string $username): array
    {
        return $this->withId($this->call('suspendacct', ['user' => $username, 'reason' => 'Suspendido por NubeConecta']), $username);
    }

    public function unsuspendAccount(string $username): array
    {
        return $this->withId($this->call('unsuspendacct', ['user' => $username]), $username);
    }

    public function changePackage(string $username, string $package): array
    {
        return $this->withId($this->call('changepackage', ['user' => $username, 'pkg' => $package]), $username);
    }

    public function terminateAccount(string $username): array
    {
        return $this->withId($this->call('removeacct', ['user' => $username]), $username);
    }

    public function accountSummary(string $username): ?array
    {
        $result = $this->call('accountsummary', ['user' => $username]);
        if (! $result['ok']) {
            return null;
        }
        $acct = $result['raw']['data']['acct'][0] ?? null;

        return is_array($acct) ? $acct : null;
    }

    /**
     * Lista todas las cuentas cPanel que ve el usuario (root o revendedor), con sus
     * campos tal como los entrega WHM (`data.acct`): user, domain, email, plan,
     * suspended, startdate, ip, diskused, disklimit, owner… Solo lectura; usada por
     * la migración desde WHM (importador §28). Devuelve [] si falla (nunca lanza).
     *
     * @return list<array<string, mixed>>
     */
    public function listAccounts(): array
    {
        $result = $this->call('listaccts', []);
        $accts = data_get($result['raw'] ?? [], 'data.acct');

        return $result['ok'] && is_array($accts) ? array_values($accts) : [];
    }

    public function createUserSession(string $username, string $service = 'cpaneld'): array
    {
        $result = $this->call('create_user_session', ['user' => $username, 'service' => $service]);
        $url = data_get($result['raw'] ?? [], 'data.url');
        if ($result['ok'] && is_string($url) && $url !== '') {
            return ['ok' => true, 'url' => $url];
        }

        // Nunca se devuelve `raw` (podría contener la URL de sesión).
        return ['ok' => false, 'error' => $result['error'] ?? 'whm_no_session_url'];
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string}
     */
    private function call(string $function, array $query): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'whm_not_configured'];
        }
        try {
            $response = $this->http()->get($this->url($function), ['api.version' => 1] + $query);
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'whm_unreachable'];
        } catch (Throwable $e) {
            // Solo la clase: el mensaje podría incluir la URL o cabeceras.
            Log::warning('whm.request_failed', ['function' => $function, 'exception' => $e::class]);

            return ['ok' => false, 'error' => 'whm_request_failed'];
        }

        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            Log::warning('whm.http_error', ['function' => $function, 'status' => $response->status()]);

            return ['ok' => false, 'error' => 'whm_http_'.$response->status()];
        }
        $meta = (array) ($json['metadata'] ?? []);
        if ((int) ($meta['result'] ?? 0) !== 1) {
            $reason = trim((string) ($meta['reason'] ?? ''));

            return ['ok' => false, 'error' => $reason !== '' ? $reason : 'whm_error', 'raw' => $json];
        }

        return ['ok' => true, 'raw' => $json];
    }

    /** @param array{ok: bool, external_id?: string, raw?: array<string, mixed>, error?: string} $result */
    private function withId(array $result, string $username): array
    {
        if ($result['ok']) {
            $result['external_id'] = $username;
        }

        return $result;
    }

    private function http(): PendingRequest
    {
        $request = Http::withHeaders(['Authorization' => 'whm '.$this->str('username').':'.$this->str('token')])
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 20));
        if (! filter_var($this->config['verify_tls'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    private function url(string $function): string
    {
        $host = preg_replace('#^https?://#i', '', rtrim($this->str('host'), '/'));
        $host = str_contains((string) $host, ':') ? $host : $host.':2087';

        return "https://{$host}/json-api/{$function}";
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
