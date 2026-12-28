<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Connectors;

use App\Modules\Monitoring\Contracts\BackupToolGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Adaptador REAL hacia el respaldo de un nodo cPanel/WHM. Lee los puntos de
 * restauración de un usuario cPanel por el paso a UAPI de WHM
 * (`/json-api/cpanel` → módulo `Backup`, apiversion 3) con cabecera
 * "Authorization: whm USER:TOKEN"; las credenciales salen de la Bóveda de la
 * cuenta de proveedor (nunca de .env). Es de SOLO LECTURA salvo `triggerBackup`,
 * que escribe en el nodo y por eso solo se ofrece (capacidad `trigger`) cuando el
 * operador lo habilita con `hub.provisioning.backup.allow_trigger`.
 *
 * Nunca lanza: ante no configurado, red caída o respuesta inesperada devuelve
 * `ok=false` y el llamador cae a tarea asistida. Si el nodo corre JetBackup en vez
 * del respaldo de cPanel, su API va en un conector aparte (`JetBackupConnector`);
 * este cubre el respaldo nativo de cPanel/WHM.
 */
final class CpanelBackupConnector implements BackupToolGateway
{
    /** @param array<string, mixed> $config host, username, token, verify_tls, timeout, allow_trigger (de hub.provisioning.backup + Bóveda) */
    public function __construct(private readonly array $config) {}

    public function isConfigured(): bool
    {
        return $this->str('host') !== '' && $this->str('token') !== '';
    }

    public function capabilities(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }
        // Leer es seguro; disparar (escritura en el nodo) solo si el operador lo habilita.
        return filter_var($this->config['allow_trigger'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? ['list', 'trigger']
            : ['list'];
    }

    public function listBackups(string $target): array
    {
        $target = trim($target);
        if ($target === '') {
            return ['ok' => false, 'error' => 'backup_no_target'];
        }
        $result = $this->uapi($target, 'list_backups');
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'backup_list_failed'];
        }
        $data = $this->uapiData($result['raw'] ?? []);
        if ($data === null) {
            return ['ok' => false, 'error' => 'backup_list_unexpected'];
        }

        $backups = [];
        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }
            $ext = $this->firstString($row, ['backup_id', 'backupID', 'id', 'backup_point', 'file', 'fileName']);
            $startedAt = $this->normalizeTime($this->firstString($row, ['localtime', 'time', 'date', 'created', 'started_at', 'mtime']));
            if ($ext === '' || $startedAt === null) {
                continue;
            }
            $location = $this->firstString($row, ['file', 'path', 'location', 'fileName']);
            $size = $this->firstNumeric($row, ['size', 'size_bytes', 'bytes']);
            $backups[] = array_filter([
                'external_id' => $ext,
                // list_backups solo devuelve copias ya completadas.
                'status' => 'succeeded',
                'started_at' => $startedAt,
                'size_bytes' => $size,
                'location' => $location !== '' ? $location : null,
            ], static fn ($v) => $v !== null);
        }

        return ['ok' => true, 'backups' => $backups];
    }

    public function triggerBackup(string $target): array
    {
        $target = trim($target);
        if ($target === '') {
            return ['ok' => false, 'error' => 'backup_no_target'];
        }
        $result = $this->uapi($target, 'fullbackup_to_homedir');
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'backup_trigger_failed'];
        }
        if ((int) data_get($result['raw'] ?? [], 'result.status', data_get($result['raw'] ?? [], 'cpanelresult.status', 0)) !== 1) {
            return ['ok' => false, 'error' => 'backup_trigger_rejected'];
        }
        // El respaldo completo corre asíncrono y la API no da un id estable: se
        // sintetiza uno único por disparo para seguir la corrida bajo demanda.
        $data = (array) ($this->uapiData($result['raw'] ?? []) ?? []);
        $ext = $this->firstString(is_array($data[0] ?? null) ? $data[0] : $data, ['backup_id', 'id', 'pid']);

        return [
            'ok' => true,
            'external_id' => $ext !== '' ? $ext : 'ondemand-'.$target.'-'.now()->format('YmdHis'),
            'started_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Paso a UAPI de WHM para un usuario cPanel (módulo Backup, apiversion 3).
     *
     * @return array{ok: bool, raw?: array<string, mixed>, error?: string}
     */
    private function uapi(string $user, string $func): array
    {
        return $this->call('json-api/cpanel', [
            'cpanel_jsonapi_user' => $user,
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => 'Backup',
            'cpanel_jsonapi_func' => $func,
        ]);
    }

    /**
     * Extrae la lista `data` de la respuesta UAPI, tolerando las dos formas que
     * devuelve WHM (`result.data` en v3, `cpanelresult.data` en el paso clásico).
     * Devuelve null si la API reportó un error lógico o la forma es inesperada.
     *
     * @param  array<string, mixed>  $raw
     * @return list<mixed>|null
     */
    private function uapiData(array $raw): ?array
    {
        $data = data_get($raw, 'result.data', data_get($raw, 'cpanelresult.data'));

        return is_array($data) ? array_values($data) : null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     */
    private function firstString(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && is_scalar($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     */
    private function firstNumeric(array $row, array $keys): ?int
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && is_numeric($row[$key])) {
                return (int) $row[$key];
            }
        }

        return null;
    }

    /** Normaliza una marca de tiempo (epoch o texto) a ISO-8601, o null si no se entiende. */
    private function normalizeTime(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }
        try {
            return ctype_digit($raw)
                ? \Illuminate\Support\Carbon::createFromTimestamp((int) $raw)->toIso8601String()
                : \Illuminate\Support\Carbon::parse($raw)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Llamada HTTP de solo lectura que nunca lanza (lista para el endpoint real).
     * El token solo vive en config/Bóveda y nunca se registra ni se devuelve.
     *
     * @param  array<string, scalar>  $query
     * @return array{ok: bool, raw?: array<string, mixed>, error?: string}
     */
    private function call(string $path, array $query): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'error' => 'backup_not_configured'];
        }
        try {
            $response = $this->http()->get($this->url($path), $query);
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => 'backup_unreachable'];
        } catch (Throwable $e) {
            Log::warning('backup.request_failed', ['exception' => $e::class]);

            return ['ok' => false, 'error' => 'backup_request_failed'];
        }
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            return ['ok' => false, 'error' => 'backup_http_'.$response->status()];
        }

        return ['ok' => true, 'raw' => $json];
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

    private function url(string $path): string
    {
        $host = preg_replace('#^https?://#i', '', rtrim($this->str('host'), '/'));
        $host = str_contains((string) $host, ':') ? $host : $host.':2087';

        return "https://{$host}/{$path}";
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
