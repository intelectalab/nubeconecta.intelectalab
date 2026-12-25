<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Contracts\RegistrarGateway;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainContact;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Services\Models\Service;
use App\Shared\Http\Problem\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Registro de un dominio comprado y PAGADO (RN-DOM-020 a RN-DOM-022).
 *
 * Registrar es una compra real: cada intento se reserva en `provisioning_runs` ANTES de llamar, se
 * comprueba en el registrador que siga libre y, si un intento quedó sin respuesta, el siguiente mira
 * primero si ya se compró. Lo que no puede resolverse solo queda como tarea para Soporte.
 */
final class DomainRegistrationService extends PaidDomainOrder
{
    public const OPERATION = 'register_domain';

    protected const KEY = 'register-domain:';

    protected const CAPABILITY = 'register';

    protected const PRICE = 'register';

    protected const TASK = 'Registrar el dominio';

    protected const EVENT = 'domain.registration_needs_attention';

    /**
     * Pregunta al registrador que haría la compra, si hay uno conectado. null: no hay o no respondió.
     *
     * @return 'available'|'taken'|'premium'|null
     */
    public function precheck(string $tld, string $domain): ?string
    {
        $account = $this->accountFor($tld);
        $result = $account === null ? ['ok' => false] : $this->registrar->connectorFor($account)->checkAvailability($domain);
        if (! ($result['ok'] ?? false)) {
            return null;
        }

        return ! ($result['available'] ?? false) ? 'taken' : (($result['premium'] ?? false) ? 'premium' : 'available');
    }

    /**
     * Un intento de registro de la línea del pedido.
     *
     * @return array{state: 'registered'|'busy'|'retry'|'manual', message: string}
     */
    public function attempt(string $itemId, bool $byStaff = false): array
    {
        $item = $this->item($itemId);
        $domain = (string) $item->config['domain'];
        $tld = (string) $item->config['tld'];
        $account = $this->accountFor($tld);

        $run = $this->claim($item, $account?->connector);
        if (is_string($run)) {
            return ['state' => $run === 'done' ? 'registered' : 'busy', 'message' => $run === 'done' ? 'El dominio ya está registrado.' : 'Ya hay un intento en curso.'];
        }
        if ($account === null) {
            return $this->manual($item, $run, 'validation', 'La extensión .'.$tld.' no tiene un registrador conectado que permita registrar por API.');
        }
        if (($reason = $this->costProblem($tld, (string) $account->provider_id, $item)) !== null) {
            return $this->manual($item, $run, 'validation', $reason);
        }

        $connector = $this->registrar->connectorFor($account);
        $mine = $connector->getDomain($domain);
        if ($mine['ok'] ?? false) {
            // Solo se adopta si un intento anterior pudo haberlo comprado.
            return $run->uncertain ? $this->finish($item, $run, $account, $connector, $mine)
                : $this->manual($item, $run, 'validation', 'El dominio ya estaba en la cuenta del registrador antes de esta compra.');
        }
        $check = $connector->checkAvailability($domain);
        if (! ($check['ok'] ?? false)) {
            return $this->later($item, $run, (string) ($check['error'] ?? 'El registrador no respondió.'));
        }
        if (! ($check['available'] ?? false)) {
            return $run->uncertain ? $this->later($item, $run, 'El registrador aún no confirma si completó la compra anterior.')
                : $this->manual($item, $run, 'validation', 'El dominio ya no está libre. Ofrezca otro nombre al cliente o devuelva el pago.');
        }
        if ($check['premium'] ?? false) {
            return $this->manual($item, $run, 'validation', 'El dominio tiene un precio especial (premium) en el registrador. No se compró.');
        }

        $nameservers = $this->registrar->resolveNameservers(null);
        $result = $connector->register($domain, 1, (array) $item->config['registrant'], count($nameservers) >= 2 ? $nameservers : [], $run->key);
        if ($result['ok'] ?? false) {
            return $this->finish($item, $run, $account, $connector, $connector->getDomain($domain) + $result, (string) ($result['warning'] ?? ''));
        }
        $mine = $connector->getDomain($domain);
        if ($mine['ok'] ?? false) {
            return $this->finish($item, $run, $account, $connector, $mine); // respondió con error, pero sí registró
        }
        $error = (string) ($result['error'] ?? 'El registrador rechazó el registro.');

        return ($result['no_reply'] ?? false) ? $this->later($item, $run, $error) : $this->manual($item, $run, 'unknown', $error);
    }

    /** El operador lo registró fuera del sistema (extensiones sin API, como .pe). */
    public function completeManually(string $itemId, string $expiresAt, ?string $accountId): void
    {
        $item = $this->item($itemId);
        $account = $accountId === null ? null : ProviderAccount::query()->with('provider')->findOrFail($accountId);
        if ($account !== null && ($account->provider?->type !== 'registrar' || $account->owner !== 'company')) {
            throw ProblemException::validation(['provider_account_id' => ['Elija una cuenta de registrador de su empresa.']]);
        }
        $run = $this->claim($item, null);
        if (is_string($run)) {
            throw new ProblemException(409, $run === 'done' ? 'domain_already_registered' : 'registration_in_progress', $run === 'done' ? 'Este dominio ya está registrado en el sistema.' : 'Hay un intento en curso. Espere tres minutos.');
        }
        try {
            $this->store($item, $run, $account, ['expires_at' => $expiresAt], 'manual');
        } catch (\Throwable $e) {
            $this->close($run, 'failed', 'validation', 'No se pudo guardar el registro manual.');
            throw $e;
        }
    }

    /** Estado del registro de cada dominio del pedido, para el panel. @return list<array<string, mixed>> */
    public function forOrder(string $orderId): array
    {
        $out = [];
        foreach (DB::table('order_items')->where('organization_id', $this->organization->id())->where('order_id', $orderId)->whereRaw("config->>'kind' = ?", [self::OPERATION])->orderBy('created_at')->get() as $row) {
            $config = json_decode((string) $row->config, true);
            $run = $this->lastRun((string) $row->id);
            $domain = $row->service_id === null ? null : Domain::query()->where('service_id', $row->service_id)->where('name', $config['domain'])->first();
            $state = match (true) {
                $domain !== null => 'registered',
                $run === null => 'pending',
                $run->status === 'running' => 'in_progress',
                (json_decode((string) $run->response, true)['next'] ?? null) === 'retry' => 'retrying',
                default => 'needs_attention',
            };
            $out[] = [
                'order_item_id' => $row->id, 'kind' => 'registration', 'domain' => $config['domain'], 'tld' => $config['tld'], 'state' => $state,
                'message' => $state === 'registered' ? null : $run?->last_error, 'attempts' => (int) ($run->attempt ?? 0),
                'last_attempt_at' => $run?->started_at === null ? null : CarbonImmutable::parse($run->started_at)->toIso8601String(),
                'domain_id' => $domain?->id, 'registry_expires_at' => $domain?->registry_expires_at?->toDateString(),
            ];
        }

        return $out;
    }

    /** @return array{state: 'registered'|'manual', message: string} */
    private function finish(object $item, object $run, ProviderAccount $account, RegistrarGateway $connector, array $info, string $warning = ''): array
    {
        try {
            $domain = $this->store($item, $run, $account, $info, $connector->provider());
        } catch (\Throwable $e) {
            // El dominio YA está comprado: no puede perderse en un registro técnico.
            report($e);

            return $this->manual($item, $run, 'unknown', 'El dominio se compró en el registrador, pero no se pudo guardar en el sistema: '.($e instanceof ProblemException ? $e->getMessage() : 'error interno').' No lo compre otra vez.', true);
        }
        if ($warning !== '' || $domain->registry_expires_at === null) {
            $this->task($item, 'Revisar el dominio recién registrado '.$domain->name, trim($warning.($domain->registry_expires_at === null ? ' El registrador no informó el vencimiento: sincronice la cuenta.' : '')), 'medium');
        }

        return ['state' => 'registered', 'message' => 'Dominio registrado.'];
    }

    private function store(object $item, object $run, ?ProviderAccount $account, array $info, string $mode): Domain
    {
        return DB::transaction(function () use ($item, $run, $account, $info, $mode): Domain {
            $config = $item->config;
            $service = Service::query()->lockForUpdate()->findOrFail($item->service_id);
            $domain = Domain::query()->where('name', $config['domain'])->first();
            if ($domain !== null && $domain->customer_id !== null && ((string) $domain->customer_id !== (string) $item->customer_id || ($domain->service_id !== null && $domain->service_id !== $item->service_id))) {
                throw new ProblemException(409, 'domain_belongs_to_other', 'Ese dominio ya figura en el sistema con otro cliente u otro servicio.');
            }
            // La fecha que manda es la del registrador (RN-DOM-001); si no la informó, queda vacía hasta sincronizar.
            $expires = empty($info['expires_at']) ? null : CarbonImmutable::parse($info['expires_at'])->startOfDay();
            $domain ??= new Domain;
            $domain->forceFill([
                'name' => $config['domain'], 'tld' => $config['tld'], 'provider_account_id' => $account?->id, 'customer_id' => $item->customer_id, 'service_id' => $item->service_id,
                'holder' => 'customer', 'registered_at' => now()->toDateString(), 'registry_expires_at' => $expires?->toDateString(), 'auto_renew' => false, 'status' => 'active',
                'lock' => (bool) ($info['locked'] ?? true), 'nameservers' => array_values((array) ($info['nameservers'] ?? [])),
                'sync_mode' => $mode === 'manual' ? 'manual' : 'api', 'last_synced_at' => $mode === 'manual' ? null : now(),
            ])->save();
            $r = (array) $config['registrant'];
            foreach (DomainContact::ROLES as $role) {
                $contact = DomainContact::query()->where('domain_id', $domain->id)->where('role', $role)->first() ?? new DomainContact;
                $contact->forceFill(['domain_id' => $domain->id, 'role' => $role, 'name' => $r['name'], 'company' => $r['company'] ?? null, 'email' => $r['email'], 'phone' => $r['phone'], 'address' => $r['address']])->save();
            }
            // El cliente no puede quedar con una fecha posterior a la real: parecería un periodo ya pagado (RN-DOM-018).
            if ($expires !== null && ($service->commercial_due_date === null || $service->commercial_due_date->gt($expires))) {
                $service->forceFill(['commercial_due_date' => $expires->toDateString()])->save();
            }
            if ($service->status === 'pending') {
                $this->lifecycle->transition($service, 'activate', 'Dominio registrado', null, 'order');
            }
            $this->close($run, 'succeeded', null, null, (string) $domain->id);
            $this->audit->record('domain.registered', 'domain', (string) $domain->id, null, $domain->refresh()->attributesToArray(), ['provider' => $mode, 'order_id' => $item->order_id], $item->customer_id, auth()->id() === null ? ['type' => 'system', 'id' => null] : []);

            return $domain;
        });
    }
}
