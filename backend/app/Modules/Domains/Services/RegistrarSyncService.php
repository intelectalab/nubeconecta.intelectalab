<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Contracts\RegistrarGateway;
use App\Modules\Domains\Models\Domain;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Cablea el conector de un registrador con sus credenciales de la Bóveda y
 * sincroniza los dominios de una cuenta de proveedor. La sincronización es SOLO
 * LECTURA contra el registrador (getDomain por dominio local): trae vencimiento,
 * bloqueo y nameservers reales y los sella localmente; nunca registra, renueva ni
 * cambia nada en el registrador (eso iría con write_enabled + permiso approve).
 */
final class RegistrarSyncService
{
    public function __construct(
        private readonly RegistrarConnectorFactory $factory,
        private readonly VaultService $vault,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Nameservers del hosting a aplicar: los recibidos, o los de config por defecto
     * (DNS1/DNS2). Devuelve una lista normalizada en minúsculas y sin vacíos.
     *
     * @param  list<string>|null  $nameservers
     * @return list<string>
     */
    public function resolveNameservers(?array $nameservers): array
    {
        $ns = $nameservers ?: (array) config('hub.registrars.default_nameservers', []);

        return array_values(array_filter(array_map(
            // Tolera que lleguen como URL ("http://ns1.x.com/"): deja solo el hostname.
            static function ($n): string {
                $n = strtolower(trim((string) $n));
                $n = (string) preg_replace('#^[a-z]+://#', '', $n);  // quita esquema
                $n = explode('/', $n, 2)[0];                          // quita ruta y "/"
                $n = explode(':', $n, 2)[0];                          // quita puerto

                return $n;
            },
            $ns,
        ), static fn (string $n): bool => $n !== ''));
    }

    /**
     * Apunta un dominio a los nameservers del hosting (DNS1/DNS2) EN EL REGISTRADOR.
     * Requiere que la cuenta del registrador tenga la escritura habilitada
     * (`write_enabled`) y que el conector admita `nameservers`. Sella el cambio
     * localmente y lo audita. No lanza por fallos de red: devuelve `ok=false`.
     *
     * @param  list<string>|null  $nameservers  nulo = usa los de config por defecto
     * @return array{ok: bool, nameservers?: list<string>, error?: string}
     */
    public function applyNameservers(Domain $domain, ?array $nameservers = null): array
    {
        $account = $domain->provider_account_id
            ? ProviderAccount::query()->find($domain->provider_account_id)
            : null;
        if ($account === null) {
            return ['ok' => false, 'error' => 'El dominio no tiene una cuenta de registrador asociada.'];
        }
        if (! $account->write_enabled) {
            return ['ok' => false, 'error' => 'La escritura al registrador está desactivada para esta cuenta. Actívala en Servicios externos.'];
        }

        $ns = $this->resolveNameservers($nameservers);
        if (count($ns) < 2) {
            return ['ok' => false, 'error' => 'Configura al menos dos nameservers (DNS1 y DNS2) en los ajustes o envíalos en la solicitud.'];
        }

        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }
        if (! in_array('nameservers', $connector->capabilities(), true)) {
            return ['ok' => false, 'error' => 'Este registrador no permite fijar nameservers por API.'];
        }

        $result = $connector->setNameservers((string) $domain->name, $ns, 'ns:'.$domain->id);
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'El registrador rechazó el cambio de nameservers.'];
        }

        $before = ['nameservers' => $domain->nameservers ?? []];
        $domain->forceFill(['nameservers' => $ns, 'last_synced_at' => now(), 'sync_mode' => 'api'])->save();
        $this->audit->record('domain.nameservers.set', 'domain', (string) $domain->id, $before, ['nameservers' => $ns], ['provider' => $connector->provider()]);

        return ['ok' => true, 'nameservers' => $ns];
    }

    /**
     * Renueva el dominio en el registrador por API y adelanta `registry_expires_at`
     * `$years` años. Exige cuenta con escritura habilitada (`write_enabled`), conector
     * configurado y capacidad `renew`; si falta algo, `manual=true` para que el caso de
     * uso cree una tarea asistida. No lanza por fallos de red: devuelve `ok=false`.
     *
     * @return array{ok: bool, manual: bool, expires_at?: string, error?: string}
     */
    public function renewDomain(Domain $domain, int $years = 1): array
    {
        $years = max(1, $years);
        $account = $domain->provider_account_id
            ? ProviderAccount::query()->find($domain->provider_account_id)
            : null;
        if ($account === null) {
            return ['ok' => false, 'manual' => true, 'error' => 'El dominio no tiene una cuenta de registrador asociada.'];
        }
        if (! $account->write_enabled) {
            return ['ok' => false, 'manual' => true, 'error' => 'La escritura al registrador está desactivada para esta cuenta.'];
        }

        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'manual' => true, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }
        if (! in_array('renew', $connector->capabilities(), true)) {
            return ['ok' => false, 'manual' => true, 'error' => 'Este registrador no permite renovar por API.'];
        }

        $result = $connector->renew((string) $domain->name, $years, 'renew:'.$domain->id.':'.($domain->registry_expires_at?->format('Y-m-d') ?? 'na'));
        if (! ($result['ok'] ?? false)) {
            // El registrador respondió y rechazó: no es modo manual, es un fallo a reintentar.
            return ['ok' => false, 'manual' => false, 'error' => $result['error'] ?? 'El registrador rechazó la renovación.'];
        }

        $before = ['registry_expires_at' => $domain->registry_expires_at?->toDateString()];
        $newExpiry = ($domain->registry_expires_at ?? now())->copy()->addYears($years);
        $domain->forceFill(['registry_expires_at' => $newExpiry, 'last_synced_at' => now(), 'sync_mode' => 'api'])->save();
        $this->audit->record('domain.renewed', 'domain', (string) $domain->id, $before, ['registry_expires_at' => $newExpiry->toDateString(), 'years' => $years], ['provider' => $connector->provider()]);

        return ['ok' => true, 'manual' => false, 'expires_at' => $newExpiry->toDateString()];
    }

    /** Construye el conector de la cuenta con sus credenciales de la Bóveda (lectura de sistema). */
    public function connectorFor(ProviderAccount $account): RegistrarGateway
    {
        $credentials = $this->vault->connectorCredentials('provider_account', (string) $account->id) ?? [];

        return $this->factory->for((string) $account->connector, $credentials);
    }

    /**
     * Prueba la conexión real: lista los dominios de la cuenta (confirma que la
     * credencial es válida y pertenece a una cuenta real). No modifica nada.
     *
     * @return array{ok: bool, capabilities?: list<string>, count?: int, error?: string}
     */
    public function testConnection(ProviderAccount $account): array
    {
        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }

        $result = $connector->listDomains();

        return [
            'ok' => $result['ok'],
            'capabilities' => $connector->capabilities(),
            'count' => isset($result['domains']) ? count($result['domains']) : null,
            'error' => $result['error'] ?? null,
        ];
    }

    /**
     * Importa del registrador los dominios que aún no existen localmente (solo LECTURA
     * contra el registrador). Replica el patrón de DomainService::create: `name` es el
     * FQDN en minúsculas y `tld` lo que sigue a la primera etiqueta ('foo.com.pe' → 'com.pe').
     * Los nuevos quedan sin cliente (titular empresa) para que el operador los asigne.
     * Idempotente: un dominio ya existente en la organización se omite.
     *
     * @return array{ok: bool, total?: int, created?: int, skipped?: int, failed?: int, error?: string}
     */
    public function importDomains(ProviderAccount $account): array
    {
        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }
        $result = $connector->listDomains();
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'No se pudo listar los dominios del registrador.'];
        }

        $list = (array) ($result['domains'] ?? []);
        $created = $skipped = $failed = 0;
        foreach ($list as $item) {
            $name = strtolower(trim((string) ($item['name'] ?? '')));
            if ($name === '' || ! str_contains($name, '.')) {
                $failed++;

                continue;
            }
            try {
                if (Domain::query()->where('name', $name)->exists()) {
                    $skipped++;

                    continue;
                }
                $attrs = [
                    'name' => $name, 'tld' => substr($name, (int) strpos($name, '.') + 1),
                    'provider_account_id' => $account->id, 'customer_id' => null, 'holder' => 'company', 'status' => 'active',
                ];
                if (! empty($item['expires_at'])) {
                    $attrs['registry_expires_at'] = $item['expires_at'];
                }
                if (array_key_exists('locked', $item) && $item['locked'] !== null) {
                    $attrs['lock'] = (bool) $item['locked'];
                }
                $domain = new Domain($attrs);
                $domain->sync_mode = 'api';
                $domain->last_synced_at = now();
                $domain->save();
                $created++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        DB::table('provider_accounts')->where('id', $account->id)->update(['last_synced_at' => now()]);
        $this->audit->record('domain.imported', 'provider_account', (string) $account->id, null, null, [
            'total' => count($list), 'created' => $created, 'skipped' => $skipped, 'failed' => $failed,
        ]);

        return ['ok' => true, 'total' => count($list), 'created' => $created, 'skipped' => $skipped, 'failed' => $failed];
    }

    /**
     * Sincroniza los dominios locales de la cuenta con el registrador (solo lectura).
     *
     * @return array{ok: bool, domains?: int, updated?: int, failed?: int, error?: string}
     */
    public function sync(ProviderAccount $account): array
    {
        $connector = $this->connectorFor($account);
        if (! $connector->isConfigured()) {
            return ['ok' => false, 'error' => 'Faltan credenciales del conector o el proveedor no tiene conector por API.'];
        }

        $domains = Domain::query()->where('provider_account_id', $account->id)->get();
        $updated = 0;
        $failed = 0;

        foreach ($domains as $domain) {
            $info = $connector->getDomain((string) $domain->name);
            if (! ($info['ok'] ?? false)) {
                $failed++;

                continue;
            }

            $changes = ['last_synced_at' => now(), 'sync_mode' => 'api'];
            if (! empty($info['expires_at'])) {
                $changes['registry_expires_at'] = $info['expires_at'];
            }
            if (array_key_exists('locked', $info) && $info['locked'] !== null) {
                $changes['lock'] = (bool) $info['locked'];
            }
            if (! empty($info['nameservers'])) {
                $changes['nameservers'] = $info['nameservers'];
            }
            $domain->forceFill($changes)->save();
            $updated++;
        }

        DB::table('provider_accounts')->where('id', $account->id)->update(['last_synced_at' => now()]);

        return ['ok' => true, 'domains' => $domains->count(), 'updated' => $updated, 'failed' => $failed];
    }
}
