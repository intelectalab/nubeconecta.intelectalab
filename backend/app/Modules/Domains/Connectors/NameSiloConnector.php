<?php

declare(strict_types=1);

namespace App\Modules\Domains\Connectors;

use App\Modules\Domains\Contracts\RegistrarGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * API de NameSilo (docs/08, ficha 12). La clave de API viaja como parámetro
 * `key` en la URL; todas las operaciones son GET y se pide `type=json`. Como la
 * clave viaja en la URL, este conector NUNCA registra la URL completa (solo la
 * operación y el estado) y el valor de `key` no vuelve en `raw`/`error`.
 *
 * Éxito = reply.code == 300. Credencial esperada (de la Bóveda): key.
 */
final class NameSiloConnector implements RegistrarGateway
{
    private const PRODUCTION = 'https://www.namesilo.com/api';

    private const SANDBOX = 'https://sandbox.namesilo.com/api';

    private const SUCCESS = 300;

    /** @param array<string, mixed> $config credenciales + ajustes (sandbox, timeout) */
    public function __construct(private readonly array $config) {}

    /** @param array<string, mixed> $credentials */
    public static function make(array $credentials): self
    {
        $settings = (array) config('hub.registrars.namesilo', []);

        return new self($credentials + $settings);
    }

    public function provider(): string
    {
        return 'namesilo';
    }

    public function isConfigured(): bool
    {
        return $this->str('key') !== '';
    }

    public function capabilities(): array
    {
        return ['check', 'list', 'get', 'renew', 'nameservers', 'lock'];
    }

    public function checkAvailability(string $domain): array
    {
        $result = $this->call('checkRegisterAvailability', ['domains' => $domain]);
        if (! $result['ok']) {
            return $result;
        }
        $reply = $result['reply'];
        if ($this->listed($reply['available'] ?? null, $domain)) {
            return ['ok' => true, 'available' => true, 'premium' => false];
        }
        if ($this->listed($reply['unavailable'] ?? null, $domain)) {
            return ['ok' => true, 'available' => false, 'premium' => false];
        }

        return $this->fail('NameSilo no determinó la disponibilidad del dominio.');
    }

    public function listDomains(): array
    {
        $result = $this->call('listDomains', []);
        if (! $result['ok']) {
            return $result;
        }
        $domains = [];
        foreach ($this->items($result['reply']['domains']['detail'] ?? null) as $name) {
            $name = is_array($name) ? trim((string) ($name['domain'] ?? '')) : trim((string) $name);
            if ($name !== '') {
                $domains[] = ['name' => $name, 'expires_at' => null, 'locked' => null];
            }
        }

        return ['ok' => true, 'domains' => $domains];
    }

    public function getDomain(string $domain): array
    {
        $result = $this->call('getDomainInfo', ['domain' => $domain]);
        if (! $result['ok']) {
            return $result;
        }
        $reply = $result['reply'];
        $nameservers = [];
        foreach ($this->items($reply['nameservers']['nameserver'] ?? null) as $ns) {
            $value = is_array($ns) ? trim((string) ($ns['host'] ?? $ns['nameserver'] ?? '')) : trim((string) $ns);
            if ($value !== '') {
                $nameservers[] = $value;
            }
        }

        return [
            'ok' => true,
            'name' => $domain,
            'expires_at' => $this->date((string) ($reply['expires'] ?? '')),
            'locked' => isset($reply['locked']) ? $this->bool((string) $reply['locked']) : null,
            'nameservers' => $nameservers,
        ];
    }

    public function renew(string $domain, int $years, string $idempotencyKey): array
    {
        return $this->ack($this->call('renewDomain', ['domain' => $domain, 'years' => max(1, $years)]));
    }

    public function setNameservers(string $domain, array $nameservers, string $idempotencyKey): array
    {
        $params = ['domain' => $domain];
        $i = 1;
        foreach (array_values($nameservers) as $ns) {
            $ns = trim((string) $ns);
            if ($ns !== '' && $i <= 13) {
                $params['ns'.$i] = $ns;
                $i++;
            }
        }
        if ($i === 1) {
            return $this->fail('Se requiere al menos un servidor DNS.');
        }

        return $this->ack($this->call('changeNameServers', $params));
    }

    public function setLock(string $domain, bool $locked): array
    {
        return $this->ack($this->call($locked ? 'domainLock' : 'domainUnlock', ['domain' => $domain]));
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array{ok: true, reply: array<string, mixed>}|array{ok: false, error: string}
     */
    private function call(string $operation, array $params): array
    {
        if (! $this->isConfigured()) {
            return $this->fail('El conector de NameSilo no está configurado.');
        }
        $query = ['version' => 1, 'type' => 'json', 'key' => $this->str('key')] + $params;

        try {
            $response = $this->http()->get($this->base().'/'.$operation, $query);
        } catch (ConnectionException) {
            return $this->fail('No se pudo conectar con NameSilo.');
        } catch (Throwable $e) {
            // Solo la operación: el mensaje de la excepción podría incluir la URL con `key`.
            Log::warning('namesilo.request_failed', ['operation' => $operation, 'exception' => $e::class]);

            return $this->fail('Error al consultar NameSilo.');
        }

        if (! $response->successful()) {
            Log::warning('namesilo.http_error', ['operation' => $operation, 'status' => $response->status()]);

            return $this->fail("NameSilo respondió HTTP {$response->status()}.");
        }

        $reply = $response->json('reply');
        if (! is_array($reply)) {
            return $this->fail('NameSilo devolvió una respuesta no reconocible.');
        }
        if ((int) ($reply['code'] ?? 0) !== self::SUCCESS) {
            $detail = trim((string) ($reply['detail'] ?? ''));

            return $this->fail($detail !== '' ? "NameSilo: {$detail}" : 'NameSilo rechazó la operación.');
        }

        return ['ok' => true, 'reply' => $reply];
    }

    /** NameSilo colapsa una lista de un elemento en un escalar/objeto; se normaliza a lista. */
    private function items(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if (is_array($value)) {
            return array_is_list($value) ? $value : [$value];
        }

        return [$value];
    }

    /** True si `$domain` aparece en el nodo (lista o escalar) de disponibles/no disponibles. */
    private function listed(mixed $node, string $domain): bool
    {
        $domain = strtolower(trim($domain));
        foreach ($this->items($node) as $item) {
            $name = is_array($item) ? ($item['domain'] ?? '') : $item;
            if (strtolower(trim((string) $name)) === $domain) {
                return true;
            }
        }

        return false;
    }

    /** @param array{ok: bool, reply?: array<string, mixed>, error?: string} $result */
    private function ack(array $result): array
    {
        return $result['ok'] ? ['ok' => true] : ['ok' => false, 'error' => $result['error'] ?? 'NameSilo rechazó la operación.'];
    }

    private function bool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['yes', 'true', '1'], true);
    }

    private function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $ts = strtotime($value);

        return $ts === false ? null : date('Y-m-d', $ts);
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) ($this->config['timeout'] ?? 20));
    }

    private function base(): string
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
