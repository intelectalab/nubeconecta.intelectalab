<?php

declare(strict_types=1);

namespace App\Modules\Domains\Connectors;

use App\Modules\Domains\Contracts\RegistrarGateway;
use Illuminate\Support\Facades\Cache;

/**
 * Registrador de mentira para desarrollo y demostraciones: guarda los dominios «comprados» en la
 * caché y nunca sale a la red. RegistrarConnectorFactory no lo entrega en producción.
 *
 * El comienzo del nombre provoca cada caso: `ocupado…`, `premium…`, `sinsaldo…` (rechaza la compra),
 * `corte…` (compra, pero no responde), `caido…` (no responde a nada) y `lento…` (traslado que no termina).
 * El código de traslado `MALCODIGO` hace que el traslado falle.
 */
final class SimulatedRegistrarConnector implements RegistrarGateway
{
    public const PROVIDER = 'simulated_registrar';

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function capabilities(): array
    {
        return ['check', 'list', 'get', 'register', 'transfer_in', 'renew', 'nameservers', 'lock'];
    }

    public function checkAvailability(string $domain): array
    {
        if ($this->down($domain)) {
            return $this->noReply();
        }

        return ['ok' => true, 'available' => ! str_starts_with($domain, 'ocupado') && $this->find($domain) === null, 'premium' => str_starts_with($domain, 'premium')];
    }

    public function listDomains(): array
    {
        return ['ok' => true, 'domains' => array_values(array_map(
            static fn (array $d): array => ['name' => $d['name'], 'expires_at' => $d['expires_at'], 'locked' => $d['locked']], $this->all(),
        ))];
    }

    public function getDomain(string $domain): array
    {
        if ($this->down($domain)) {
            return $this->noReply();
        }
        $found = $this->find($domain);

        return $found === null ? ['ok' => false, 'error' => 'El dominio no está en esta cuenta (simulado).'] : ['ok' => true] + $found;
    }

    public function register(string $domain, int $years, array $registrant, array $nameservers, string $idempotencyKey): array
    {
        if ($this->down($domain)) {
            return $this->noReply();
        }
        if (str_starts_with($domain, 'sinsaldo')) {
            return ['ok' => false, 'error' => 'Saldo insuficiente (simulado).'];
        }
        if (! ($this->checkAvailability($domain)['available'] ?? false)) {
            return ['ok' => false, 'error' => 'El dominio ya no está disponible (simulado).'];
        }
        $expires = now()->addYearsNoOverflow(max(1, $years))->toDateString();
        $this->put(['name' => $domain, 'expires_at' => $expires, 'locked' => true, 'nameservers' => array_values($nameservers)]);

        return str_starts_with($domain, 'corte') ? $this->noReply() : ['ok' => true, 'expires_at' => $expires];
    }

    public function transferIn(string $domain, string $authCode, string $idempotencyKey): array
    {
        if ($this->down($domain) || str_starts_with($domain, 'corte')) {
            return $this->noReply();
        }
        Cache::forever(self::PROVIDER.':transfer:'.$domain, $authCode === 'MALCODIGO' ? 'failed' : 'ok');

        return ['ok' => true, 'transfer_id' => (string) crc32($domain)];
    }

    public function transferStatus(string $domain, string $transferId): array
    {
        if ($this->down($domain)) {
            return $this->noReply();
        }
        if (str_starts_with($domain, 'lento')) {
            return ['ok' => true, 'status' => 'pending', 'message' => 'Esperando a la otra empresa (simulado).'];
        }
        if (Cache::get(self::PROVIDER.':transfer:'.$domain) !== 'ok') {
            return ['ok' => true, 'status' => 'failed', 'message' => 'El código de autorización no es válido (simulado).'];
        }
        $this->put(['name' => $domain, 'expires_at' => now()->addYearsNoOverflow(1)->addMonthsNoOverflow(4)->toDateString(), 'locked' => true, 'nameservers' => ['ns1.anterior.test', 'ns2.anterior.test']]);

        return ['ok' => true, 'status' => 'completed', 'message' => 'Completado (simulado).'];
    }

    public function renew(string $domain, int $years, string $idempotencyKey): array
    {
        $found = $this->find($domain);
        if ($found === null) {
            return ['ok' => false, 'error' => 'El dominio no está en esta cuenta (simulado).'];
        }
        $found['expires_at'] = \Carbon\CarbonImmutable::parse($found['expires_at'])->addYearsNoOverflow(max(1, $years))->toDateString();
        $this->put($found);

        return ['ok' => true, 'expires_at' => $found['expires_at']];
    }

    public function setNameservers(string $domain, array $nameservers, string $idempotencyKey): array
    {
        return $this->change($domain, ['nameservers' => array_values($nameservers)]);
    }

    public function setLock(string $domain, bool $locked): array
    {
        return $this->change($domain, ['locked' => $locked]);
    }

    /** @param array<string, mixed> $values */
    private function change(string $domain, array $values): array
    {
        $found = $this->find($domain);
        if ($found === null) {
            return ['ok' => false, 'error' => 'El dominio no está en esta cuenta (simulado).'];
        }
        $this->put($values + $found);

        return ['ok' => true];
    }

    private function down(string $domain): bool
    {
        return str_starts_with($domain, 'caido');
    }

    /** @return array{ok: false, no_reply: true, error: string} */
    private function noReply(): array
    {
        return ['ok' => false, 'no_reply' => true, 'error' => 'El registrador no respondió (simulado).'];
    }

    /** @return array<string, array<string, mixed>> */
    private function all(): array
    {
        return (array) Cache::get(self::PROVIDER, []);
    }

    /** @return array<string, mixed>|null */
    private function find(string $domain): ?array
    {
        return $this->all()[$domain] ?? null;
    }

    /** @param array<string, mixed> $data */
    private function put(array $data): void
    {
        Cache::forever(self::PROVIDER, [$data['name'] => $data] + $this->all());
    }
}
