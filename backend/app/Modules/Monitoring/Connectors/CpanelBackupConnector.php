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
 * Adaptador REAL hacia la herramienta de respaldos de un nodo cPanel/WHM. Trae ya
 * el andamiaje de HTTP (host, token, verificación TLS, llamada que nunca lanza),
 * igual que WhmConnector, para enchufarlo cuando se confirme QUÉ herramienta corre
 * el nodo (JetBackup vs. backup de cPanel) y haya credenciales en la Bóveda.
 *
 * Mientras no se confirme el endpoint, es de SOLO LECTURA y declara sin capacidades
 * (`capabilities()` vacío): el llamador lo trata como «sin API» y cae a modo manual
 * / tarea asistida, de modo que nunca ejecuta nada en un servidor real por error.
 * Rellenar `listBackups()` (y, si se habilita, `triggerBackup()`) con el endpoint
 * real del nodo es lo único que falta; el resto del mecanismo ya está construido.
 */
final class CpanelBackupConnector implements BackupToolGateway
{
    /** @param array<string, mixed> $config host, token, verify_tls, timeout (de hub.provisioning.backup + Bóveda) */
    public function __construct(private readonly array $config) {}

    public function isConfigured(): bool
    {
        return $this->str('host') !== '' && $this->str('token') !== '';
    }

    public function capabilities(): array
    {
        // Hasta confirmar la API del nodo no se declara ninguna capacidad: así el
        // sincronizador y el disparo caen a tarea asistida en vez de llamar a ciegas.
        return [];
    }

    public function listBackups(string $target): array
    {
        // TODO (al confirmar la herramienta del nodo): mapear `$target` al usuario
        // cPanel y leer sus puntos de restauración (p. ej. UAPI Backup::list_backups
        // o la API de JetBackup), devolviéndolos como {external_id,status,started_at,…}.
        unset($target);

        return ['ok' => false, 'error' => 'backup_connector_pending'];
    }

    public function triggerBackup(string $target): array
    {
        // TODO: disparar el respaldo del objetivo solo cuando la capacidad 'trigger'
        // esté habilitada y confirmada para este nodo.
        unset($target);

        return ['ok' => false, 'error' => 'backup_connector_pending'];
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
