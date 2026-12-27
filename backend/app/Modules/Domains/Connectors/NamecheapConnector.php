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

    /** Estados de traslado que ya no avanzan (tabla «Transfer Statuses» de su documentación). */
    private const TRANSFER_FAILED = [2, 4, 8, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 30, 31, 32, 33, 34, 36, 37, 45, 48, 49, 50, 51, -4, -202];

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
        return ['check', 'list', 'get', 'register', 'transfer_in', 'renew', 'nameservers', 'lock'];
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

    public function register(string $domain, int $years, array $registrant, array $nameservers, string $idempotencyKey): array
    {
        [$first, $last] = self::names((string) $registrant['name']);
        $a = $registrant['address'];
        $params = ['DomainName' => $domain, 'Years' => max(1, $years), 'AddFreeWhoisguard' => 'yes', 'WGEnabled' => 'yes'];
        foreach (['Registrant', 'Tech', 'Admin', 'AuxBilling'] as $role) {
            $params += [
                $role.'FirstName' => $first, $role.'LastName' => $last, $role.'Address1' => $a['line1'], $role.'City' => $a['city'], $role.'StateProvince' => $a['state'],
                $role.'PostalCode' => $a['postal_code'], $role.'Country' => $a['country'], $role.'Phone' => $registrant['phone'], $role.'EmailAddress' => $registrant['email'],
            ] + (! empty($registrant['company']) ? [$role.'OrganizationName' => $registrant['company']] : []);
        }
        if ($nameservers !== []) {
            $params['Nameservers'] = implode(',', $nameservers);
        }
        $result = $this->command('namecheap.domains.create', $params, true);
        if (! $result['ok']) {
            return $result;
        }
        $node = $this->first($result['xml'], 'DomainCreateResult');

        return $node === null ? $this->noReply('Namecheap no confirmó el registro.')
            : ($this->bool((string) $node['Registered']) ? ['ok' => true] : $this->fail('Namecheap no registró el dominio.'));
    }

    public function transferIn(string $domain, string $authCode, string $idempotencyKey): array
    {
        // Con símbolos, Namecheap pide el código en base64. Va por POST para que no quede en ninguna URL.
        $code = preg_match('/^[A-Za-z0-9]+$/', $authCode) === 1 ? $authCode : 'base64:'.base64_encode($authCode);
        $result = $this->command('namecheap.domains.transfer.create', ['DomainName' => $domain, 'Years' => 1, 'EPPCode' => $code, 'AddFreeWhoisguard' => 'yes', 'WGenable' => 'yes'], true);
        if (! $result['ok']) {
            return $result;
        }
        $node = $this->first($result['xml'], 'DomainTransferCreateResult');

        return $node === null ? $this->noReply('Namecheap no confirmó el traslado.')
            : ($this->bool((string) $node['Transfer']) ? ['ok' => true, 'transfer_id' => (string) $node['TransferID']] : $this->fail('Namecheap no aceptó el traslado.'));
    }

    public function transferStatus(string $domain, string $transferId): array
    {
        $result = $this->command('namecheap.domains.transfer.getStatus', ['TransferID' => $transferId]);
        $node = $result['ok'] ? $this->first($result['xml'], 'DomainTransferGetStatusResult') : null;
        if ($node === null) {
            return $result['ok'] ? $this->fail('Namecheap no devolvió el estado del traslado.') : $result;
        }
        $id = (int) $node['StatusID'];
        $text = trim((string) $node['Status']);
        // -22 significa dos cosas en su tabla (esperando el código o dato inválido): decide el texto.
        $failed = in_array($id, self::TRANSFER_FAILED, true) || ($id === -22 && preg_match('/cancel|invalid/i', $text) === 1);

        return ['ok' => true, 'status' => $id === 5 ? 'completed' : ($failed ? 'failed' : 'pending'), 'message' => $text !== '' ? 'Namecheap: '.$text : 'Namecheap: estado '.$id];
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
    private function command(string $command, array $params, bool $post = false): array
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
            // El registro lleva muchos datos: Namecheap recomienda POST.
            $response = $post ? $this->http()->asForm()->post($this->endpoint(), $query) : $this->http()->get($this->endpoint(), $query);
        } catch (ConnectionException) {
            return $this->noReply('No se pudo conectar con Namecheap.');
        } catch (Throwable $e) {
            // Solo la clase: el mensaje podría incluir la URL con el ApiKey.
            Log::warning('namecheap.request_failed', ['command' => $command, 'exception' => $e::class]);

            return $this->noReply('Error al consultar Namecheap.');
        }

        if (! $response->successful()) {
            Log::warning('namecheap.http_error', ['command' => $command, 'status' => $response->status()]);

            return $this->noReply("Namecheap respondió HTTP {$response->status()}.");
        }

        $xml = $this->parse($response->body());
        if ($xml === null) {
            return $this->noReply('Namecheap devolvió una respuesta no reconocible.');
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

    /** Nombre y apellido por separado; con una sola palabra se repite, porque ambos son obligatorios. @return array{0: string, 1: string} */
    public static function names(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [$name];

        return [$parts[0], $parts[1] ?? $parts[0]];
    }

    /** @return array{ok: false, no_reply: true, error: string} */
    private function noReply(string $error): array
    {
        return ['ok' => false, 'no_reply' => true, 'error' => $error];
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
