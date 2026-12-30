<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Services;

use App\Modules\Monitoring\Models\Monitor;
use App\Shared\Http\OutboundUrlGuard;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sondeo de un monitor. `check()` devuelve un estado de `Monitor::STATUSES`, o `null`
 * cuando el tipo no se sondea desde aquí (heartbeat es PUSH; mail_reputation y external
 * dependen de integraciones): el job solo refresca `last_checked_at` y deja el estado.
 * Nunca lanza: cualquier fallo de red/timeout cuenta como `down`.
 *
 * SSRF: el `target` lo configura el usuario, así que antes de sondear se valida que el
 * host resuelva a una IP pública (OutboundUrlGuard). Un destino privado, local, de
 * metadatos o reservado se trata como `down`; así el sondeo no sirve de escáner de
 * puertos ni de oráculo de vida sobre la red interna.
 */
final class MonitorProbe
{
    private const SLOW_SECONDS = 3.0;
    private const SSL_WARN_DAYS = 14;

    public function __construct(private readonly OutboundUrlGuard $guard) {}

    /** El host de destino no resuelve o resuelve a una dirección no pública. */
    private function targetIsBlocked(string $host): bool
    {
        return $host === '' || $this->guard->error('https://'.$host) !== null;
    }

    public function check(Monitor $monitor): ?string
    {
        try {
            return match ($monitor->type) {
                // LIMITACIÓN: `keyword` no tiene campo para la palabra clave, así que por ahora
                // solo se verifica la respuesta 2xx, igual que `http` (no se revisa el contenido).
                'http', 'keyword' => $this->http((string) $monitor->target),
                'port' => $this->port((string) $monitor->target),
                'ssl' => $this->ssl((string) $monitor->target),
                'ping' => $this->ping((string) $monitor->target),
                'dns' => $this->dns((string) $monitor->target),
                default => null,
            };
        } catch (Throwable) {
            return 'down';
        }
    }

    private function http(string $target): string
    {
        $url = preg_match('#^https?://#i', $target) ? $target : 'https://'.$target;
        $start = microtime(true);
        try {
            $pins = $this->guard->pins($url, $this->guard->check($url)); // valida y fija las IP verificadas
        } catch (Throwable) {
            return 'down'; // destino privado/reservado o host que no resuelve
        }
        try {
            $res = Http::timeout(10)->withoutRedirecting()
                ->withOptions($pins !== [] ? ['curl' => [CURLOPT_RESOLVE => $pins]] : [])
                ->get($url);
        } catch (Throwable) {
            return 'down';
        }
        if (! ($res->successful() || $res->redirect())) {
            return 'down';
        }

        return (microtime(true) - $start) > self::SLOW_SECONDS ? 'degraded' : 'up';
    }

    /** @return array{0: string, 1: int} */
    private function hostPort(string $target, int $defaultPort): array
    {
        $target = preg_replace('#^[a-z]+://#i', '', trim($target)) ?? '';
        $target = explode('/', $target)[0];
        if (preg_match('/^(.+):(\d{1,5})$/', $target, $m)) {
            return [$m[1], (int) $m[2]];
        }

        return [$target, $defaultPort];
    }

    private function tcp(string $host, int $port, float $timeout): bool
    {
        if ($host === '' || $port < 1 || $port > 65535) {
            return false;
        }
        $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if ($fp === false) {
            return false;
        }
        fclose($fp);

        return true;
    }

    private function port(string $target): string
    {
        [$host, $port] = $this->hostPort($target, 0);
        if ($this->targetIsBlocked($host)) {
            return 'down';
        }

        return $this->tcp($host, $port, 5.0) ? 'up' : 'down';
    }

    /** Best-effort: ICMP no es fiable en contenedor, así que se prueba TCP 443 y luego 80. */
    private function ping(string $target): string
    {
        [$host] = $this->hostPort($target, 443);
        if ($this->targetIsBlocked($host)) {
            return 'down';
        }

        return ($this->tcp($host, 443, 3.0) || $this->tcp($host, 80, 3.0)) ? 'up' : 'down';
    }

    private function dns(string $target): string
    {
        [$host] = $this->hostPort($target, 0);
        if ($this->targetIsBlocked($host)) {
            return 'down';
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA | DNS_CNAME);
        if (is_array($records) && $records !== []) {
            return 'up';
        }

        return gethostbyname($host) !== $host ? 'up' : 'down';
    }

    private function ssl(string $target): string
    {
        [$host, $port] = $this->hostPort($target, 443);
        if ($this->targetIsBlocked($host)) {
            return 'down';
        }
        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true, 'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host,
        ]]);
        $fp = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $ctx);
        if ($fp === false) {
            return 'down'; // no conecta, cadena inválida o nombre que no coincide
        }
        $params = stream_context_get_params($fp);
        fclose($fp);
        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        $info = $cert ? openssl_x509_parse($cert) : false;
        if (! is_array($info) || ! isset($info['validTo_time_t'])) {
            return 'down';
        }
        $daysLeft = ((int) $info['validTo_time_t'] - time()) / 86400;
        if ($daysLeft <= 0) {
            return 'down';
        }

        return $daysLeft <= self::SSL_WARN_DAYS ? 'degraded' : 'up';
    }
}
