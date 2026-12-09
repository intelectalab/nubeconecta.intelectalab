<?php

declare(strict_types=1);

namespace App\Modules\Domains\Connectors;

use App\Modules\Domains\Contracts\RegistrarGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;
use Throwable;

/**
 * API XML de Namecheap (docs/08, ficha 11). Parámetros de autenticación:
 * ApiUser, ApiKey, UserName y ClientIp (una IPv4 en lista blanca). Todas las
 * respuestas son XML envueltas en <ApiResponse Status="OK|ERROR">. El ApiKey
 * nunca se registra ni se devuelve en `raw`/`error`.
 *
 * Credenciales esperadas (de la Bóveda): api_user, api_key, username, client_ip.
 */
final class NamecheapConnector implements RegistrarGateway
{
    private const PRODUCTION = 'https://api.namecheap.com/xml.response';

    private const SANDBOX = 'https://api.sandbox.namecheap.com/xml.response';

    /** @param array<string, mixed> $config credenciales + ajustes (sandbox, timeout) */
    public function __construct(private readonly array $config) {}

    /**
     * Combina las credenciales recibidas (Bóveda) con los ajustes no secretos de
     * config/hub (sandbox, timeout).
     *
     * @param array<string, mixed> $credentials
     */
    public static function make(array $credentials): self
    {
        $settings = (array) config('hub.registrars.namecheap', []);

        return new self($credentials + $settings);
    }

    public function provider(): string
    {
        return 'namecheap';
    }

    public function isConfigured(): bool
    {
        foreach (['api_user', 'api_key', 'username', 'client_ip'] as $key) {
            if ($this->str($key) === '') {
                return false;
            }
        }

        return true;
    }

    public function capabilities(): array
    {
        return ['check', 'list', 'get', 'renew', 'nameservers', 'lock'];
    }

    public function checkAvailability(string $domain): array
    {
        $result = $this->command('namecheap.domains.check', ['DomainList' => $domain]);
        if (! $result['ok']) {
            return $result;
        }
        $node = $this->first($result['xml'], 'DomainCheckResult');
        if ($node === null) {
            return $this->fail('Namecheap no devolvió el resultado de disponibilidad.');
        }

        return [
            'ok' => true,
            'available' => $this->bool((string) $node['Available']),
            'premium' => $this->bool((string) $node['IsPremiumName']),
        ];
    }

    public function listDomains(): array
    {
        $result = $this->command('namecheap.domains.getList', ['PageSize' => 100]);
        if (! $result['ok']) {
            return $result;
        }
        $domains = [];
        foreach ($result['xml']->xpath('//Domain') ?: [] as $node) {
            $name = trim((string) $node['Name']);
            if ($name === '') {
                continue;
            }
            $domains[] = [
                'name' => $name,
                'expires_at' => $this->date((string) $node['Expires']),
                'locked' => isset($node['IsLocked']) ? $this->bool((string) $node['IsLocked']) : null,
            ];
        }

        return ['ok' => true, 'domains' => $domains];
    }

    public function getDomain(string $domain): array
    {
        $result = $this->command('namecheap.domains.getInfo', ['DomainName' => $domain]);
        if (! $result['ok']) {
            return $result;
        }
        $info = $this->first($result['xml'], 'DomainGetInfoResult');
        if ($info === null) {
            return $this->fail('Namecheap no devolvió la información del dominio.');
        }
        $details = $this->first($result['xml'], 'DomainDetails');
        $nameservers = [];
        foreach ($result['xml']->xpath('//Nameserver') ?: [] as $ns) {
            $value = trim((string) $ns);
            if ($value !== '') {
                $nameservers[] = $value;
            }
        }

        return [
            'ok' => true,
            'name' => trim((string) $info['DomainName']) ?: $domain,
            'expires_at' => $details !== null ? $this->date((string) $details->ExpiredDate) : null,
            'locked' => isset($info['IsLocked']) ? $this->bool((string) $info['IsLocked']) : null,
            'nameservers' => $nameservers,
        ];
    }

    public function renew(string $domain, int $years, string $idempotencyKey): array
    {
        return $this->ack($this->command('namecheap.domains.renew', [
            'DomainName' => $domain, 'Years' => max(1, $years),
        ]));
    }

    public function setNameservers(string $domain, array $nameservers, string $idempotencyKey): array
    {
        [$sld, $tld] = $this->split($domain);
        if ($tld === '') {
            return $this->fail('Nombre de dominio inválido para Namecheap.');
        }

        return $this->ack($this->command('namecheap.domains.dns.setCustom', [
            'SLD' => $sld, 'TLD' => $tld, 'Nameservers' => implode(',', $nameservers),
        ]));
    }

    public function setLock(string $domain, bool $locked): array
    {
        return $this->ack($this->command('namecheap.domains.setRegistrarLock', [
            'DomainName' => $domain, 'LockAction' => $locked ? 'LOCK' : 'UNLOCK',
        ]));
    }

    /**
     * Ejecuta un comando y devuelve el XML ya parseado o un error normalizado.
     *
     * @param  array<string, scalar>  $params
     * @return array{ok: true, xml: SimpleXMLElement}|array{ok: false, error: string, raw?: array<string, mixed>}
     */
    private function command(string $command, array $params): array
    {
        if (! $this->isConfigured()) {
            return $this->fail('El conector de Namecheap no está configurado.');
        }
        $query = [
            'ApiUser' => $this->str('api_user'), 'ApiKey' => $this->str('api_key'),
            'UserName' => $this->str('username'), 'ClientIp' => $this->str('client_ip'),
            'Command' => $command,
        ] + $params;

        try {
            $response = $this->http()->get($this->endpoint(), $query);
        } catch (ConnectionException) {
            return $this->fail('No se pudo conectar con Namecheap.');
        } catch (Throwable $e) {
            // Solo la clase: el mensaje podría incluir la URL con el ApiKey.
            Log::warning('namecheap.request_failed', ['command' => $command, 'exception' => $e::class]);

            return $this->fail('Error al consultar Namecheap.');
        }

        if (! $response->successful()) {
            Log::warning('namecheap.http_error', ['command' => $command, 'status' => $response->status()]);

            return $this->fail("Namecheap respondió HTTP {$response->status()}.");
        }

        $xml = $this->parse($response->body());
        if ($xml === null) {
            return $this->fail('Namecheap devolvió una respuesta no reconocible.');
        }
        if (strtoupper((string) $xml['Status']) !== 'OK') {
            $error = '';
            foreach ($xml->xpath('//Error') ?: [] as $node) {
                $error = trim((string) $node);
                if ($error !== '') {
                    break;
                }
            }

            return $this->fail($error !== '' ? "Namecheap: {$error}" : 'Namecheap rechazó la operación.');
        }

        return ['ok' => true, 'xml' => $xml];
    }

    /** Namecheap usa un namespace por defecto; lo neutralizamos para poder usar xpath simple. */
    private function parse(string $body): ?SimpleXMLElement
    {
        $body = trim($body);
        if ($body === '') {
            return null;
        }
        $clean = str_replace('xmlns=', 'ns-neutralized=', $body);
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($clean);
        } catch (Throwable) {
            $xml = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $xml instanceof SimpleXMLElement ? $xml : null;
    }

    private function first(SimpleXMLElement $xml, string $tag): ?SimpleXMLElement
    {
        $nodes = $xml->xpath('//'.$tag);

        return ! empty($nodes) ? $nodes[0] : null;
    }

    /** @param array{ok: bool, xml?: SimpleXMLElement, error?: string, raw?: array<string, mixed>} $result */
    private function ack(array $result): array
    {
        return $result['ok'] ? ['ok' => true] : ['ok' => false, 'error' => $result['error'] ?? 'Namecheap rechazó la operación.'];
    }

    private function bool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['true', '1', 'yes'], true);
    }

    /** Namecheap da fechas MM/DD/YYYY; se normalizan a Y-m-d. */
    private function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);

        return $ts === false ? null : date('Y-m-d', $ts);
    }

    /** @return array{0: string, 1: string} SLD y TLD (todo tras el primer punto es TLD). */
    private function split(string $domain): array
    {
        $domain = strtolower(trim($domain));
        $dot = strpos($domain, '.');

        return $dot === false ? [$domain, ''] : [substr($domain, 0, $dot), substr($domain, $dot + 1)];
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) ($this->config['timeout'] ?? 20));
    }

    private function endpoint(): string
    {
        return filter_var($this->config['sandbox'] ?? false, FILTER_VALIDATE_BOOLEAN) ? self::SANDBOX : self::PRODUCTION;
    }

    /** @return array{ok: false, error: string} */
    private function fail(string $error): array
    {
        return ['ok' => false, 'error' => $error];
    }

    private function str(string $key): string
    {
        return trim((string) ($this->config[$key] ?? ''));
    }
}
