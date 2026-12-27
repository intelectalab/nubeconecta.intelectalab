<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Services\Models\Service;
use App\Modules\Vault\Services\VaultService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Traslado hacia nosotros de un dominio que el cliente tiene en otra empresa, ya PAGADO (RN-DOM-023 a RN-DOM-025).
 *
 * El código de autorización vive cifrado en la bóveda y se destruye al terminar. Si el registrador no
 * contesta al pedirlo, no se repite solo: una persona comprueba antes si la orden entró.
 */
final class DomainTransferService extends PaidDomainOrder
{
    public const OPERATION = 'transfer_domain';

    protected const KEY = 'transfer-domain:';

    protected const CAPABILITY = 'transfer_in';

    protected const PRICE = 'transfer';

    protected const TASK = 'Trasladar el dominio';

    protected const EVENT = 'domain.transfer_needs_attention';

    public function attempt(string $itemId, bool $byStaff = false): array
    {
        $item = $this->item($itemId);
        $domain = (string) $item->config['domain'];
        $tld = (string) $item->config['tld'];
        $account = $this->accountFor($tld);
        $run = $this->claim($item, $account?->connector);
        if (is_string($run)) {
            return ['state' => $run === 'done' ? 'submitted' : 'busy', 'message' => $run === 'done' ? 'El traslado ya está en trámite.' : 'Ya hay un intento en curso.'];
        }
        $code = $this->code($item);
        $where = ' El código de autorización está en la bóveda del cliente: «'.self::secretName($domain).'».';
        if ($account === null) {
            return $this->manual($item, $run, 'validation', 'La extensión .'.$tld.' no tiene un registrador conectado que acepte traslados por API. Hágalo en el registrador.'.$where);
        }
        if (($reason = $this->costProblem($tld, (string) $account->provider_id, $item)) !== null) {
            return $this->manual($item, $run, 'validation', $reason);
        }
        $connector = $this->registrar->connectorFor($account);
        $mine = $connector->getDomain($domain);
        if ($mine['ok'] ?? false) {
            // Ya llegó: lo trajo un intento anterior o alguien a mano.
            $this->arrive($item, $account, $mine, $connector->provider());
            $this->close($run, 'succeeded', null, null);

            return ['state' => 'completed', 'message' => 'El dominio ya está en su cuenta del registrador.'];
        }
        if ($run->uncertain && ! $byStaff) {
            return $this->manual($item, $run, 'transient', 'El intento anterior quedó sin respuesta. Compruebe en el registrador si el traslado ya entró antes de repetirlo.', true);
        }
        if ($code === null) {
            return $this->manual($item, $run, 'validation', 'Falta el código de autorización. Pídaselo al cliente: puede enviarlo desde su área.');
        }
        $result = $connector->transferIn($domain, $code, $run->key);
        if (! ($result['ok'] ?? false)) {
            $error = (string) ($result['error'] ?? 'El registrador rechazó el traslado.');

            return ($result['no_reply'] ?? false) ? $this->manual($item, $run, 'transient', $error.' Compruebe en el registrador si el traslado ya entró antes de repetirlo.', true)
                : $this->manual($item, $run, 'validation', $error);
        }
        $this->submitted($item, $run, $account, (string) ($result['transfer_id'] ?? ''), $connector->provider());

        return ['state' => 'submitted', 'message' => 'Traslado pedido. Suele tardar entre 5 y 7 días.'];
    }

    /** Pregunta al registrador por los traslados en trámite de la organización en curso. */
    public function checkPending(): void
    {
        foreach (DomainOperation::query()->with('domain')->where('type', 'transfer_in')->where('status', 'sent')->whereRaw("payload->>'order_item_id' is not null")->orderBy('sent_at')->limit(200)->get() as $operation) {
            rescue(fn () => $this->check($operation));
        }
    }

    private function check(DomainOperation $operation): void
    {
        $item = $this->item((string) $operation->payload['order_item_id']);
        $account = ProviderAccount::query()->find($operation->domain->provider_account_id);
        if ($account === null || ! $this->factory->supports((string) $account->connector)) {
            return;
        }
        $connector = $this->registrar->connectorFor($account);
        $status = $connector->transferStatus((string) $operation->domain->name, (string) ($operation->payload['transfer_id'] ?? ''));
        if (! ($status['ok'] ?? false)) {
            return; // no contestó: se mira en la próxima vuelta
        }
        if ($status['status'] === 'completed') {
            $info = $connector->getDomain((string) $operation->domain->name);
            if ($info['ok'] ?? false) {
                $this->arrive($item, $account, $info, $connector->provider());
            }
        } elseif ($status['status'] === 'failed') {
            $this->failed($item, $operation, (string) ($status['message'] ?? 'El registrador canceló el traslado.'));
        } elseif ($operation->sent_at->lt(now()->subDays(max(1, app(SettingsReader::class)->int('domains.transfer_in.alert_days', 10))))) {
            $this->task($item, 'Traslado demorado: '.$operation->domain->name, 'Lleva más días de lo normal. Estado en el registrador: '.($status['message'] ?? 'en trámite').'.', 'medium');
        }
    }

    /** Terminó por fuera del sistema: el personal anota la fecha real de vencimiento. */
    public function completeManually(string $itemId, string $expiresAt, ?string $accountId): void
    {
        $item = $this->item($itemId);
        $account = $accountId === null ? null : ProviderAccount::query()->findOrFail($accountId);
        if (Domain::query()->where('service_id', $item->service_id)->where('status', 'active')->exists()) {
            throw new ProblemException(409, 'domain_already_registered', 'Este traslado ya terminó.');
        }
        $this->arrive($item, $account, ['expires_at' => $expiresAt], 'manual');
    }

    /** El cliente manda otro código porque el anterior falló o faltaba. */
    public function replaceCode(string $itemId, string $code): void
    {
        $item = $this->item($itemId);
        if ($this->describe($item)['state'] !== 'needs_attention') {
            throw new ProblemException(409, 'transfer_in_progress', 'Este traslado no necesita otro código ahora.');
        }
        $vault = app(VaultService::class);
        $secret = $vault->systemSecret((string) ($item->config['secret_id'] ?? ''));
        if ($secret !== null) {
            $vault->updateValue($secret, $code);

            return;
        }
        $id = $this->storeCode((string) $item->customer_id, (string) $item->config['domain'], $code);
        DB::table('order_items')->where('id', $item->id)->update(['config' => DB::raw("config || jsonb_build_object('secret_id', '".$id."'::text)"), 'updated_at' => now()]);
    }

    /** Guarda el código cifrado; devuelve solo la referencia. */
    public function storeCode(string $customerId, string $domain, string $code): string
    {
        return (string) app(VaultService::class)->create(['kind' => 'registrar', 'name' => self::secretName($domain), 'owner_type' => 'customer', 'owner_id' => $customerId, 'customer_id' => $customerId, 'metadata' => ['purpose' => 'domain_transfer', 'domain' => $domain]], $code)->id;
    }

    /** @return list<array<string, mixed>> */
    public function forOrder(string $orderId): array
    {
        return $this->listItems(fn ($q) => $q->where('order_items.order_id', $orderId));
    }

    /** Traslados del cliente, terminados o no, para su área. @return list<array<string, mixed>> */
    public function forCustomer(string $customerId): array
    {
        return array_map(static fn (array $t): array => ['id' => $t['order_item_id'], 'domain' => $t['domain'], 'state' => $t['state'] === 'pending' || $t['state'] === 'retrying' ? 'in_progress' : $t['state'], 'requested_at' => $t['requested_at']],
            $this->listItems(fn ($q) => $q->where('orders.customer_id', $customerId)->where('orders.status', '<>', 'cancelled')));
    }

    /** @return list<array<string, mixed>> */
    private function listItems(callable $where): array
    {
        $query = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('order_items.organization_id', $this->organization->id())->whereRaw("order_items.config->>'kind' = ?", [self::OPERATION]);
        $where($query);

        return $query->orderByDesc('order_items.created_at')->limit(100)->get(['order_items.id', 'order_items.config', 'order_items.service_id', 'order_items.created_at'])
            ->map(function (object $row): array {
                $row->config = json_decode((string) $row->config, true);

                return $this->describe($row);
            })->all();
    }

    /** @return array<string, mixed> */
    private function describe(object $item): array
    {
        $run = $this->lastRun((string) $item->id);
        $domain = $item->service_id === null ? null : Domain::query()->where('service_id', $item->service_id)->where('name', $item->config['domain'])->first();
        $state = match (true) {
            $domain?->status === 'active' => 'completed',
            $run === null => 'pending',
            $run->status === 'running' => 'in_progress',
            $run->status === 'succeeded' => 'in_transfer',
            default => 'needs_attention',
        };

        return ['order_item_id' => $item->id, 'kind' => 'transfer', 'domain' => $item->config['domain'], 'tld' => $item->config['tld'], 'state' => $state, 'message' => $state === 'needs_attention' ? $run?->last_error : null,
            'attempts' => (int) ($run->attempt ?? 0), 'last_attempt_at' => $run?->started_at === null ? null : CarbonImmutable::parse($run->started_at)->toIso8601String(),
            'domain_id' => $domain?->id, 'registry_expires_at' => $domain?->registry_expires_at?->toDateString(), 'requested_at' => isset($item->created_at) ? CarbonImmutable::parse($item->created_at)->toIso8601String() : null];
    }

    private function submitted(object $item, object $run, ProviderAccount $account, string $transferId, string $provider): void
    {
        DB::transaction(function () use ($item, $run, $account, $transferId, $provider): void {
            $domain = $this->ownDomain($item);
            $domain->forceFill(['name' => $item->config['domain'], 'tld' => $item->config['tld'], 'provider_account_id' => $account->id, 'customer_id' => $item->customer_id, 'service_id' => $item->service_id, 'holder' => 'customer', 'auto_renew' => false, 'status' => 'pending_transfer', 'sync_mode' => 'api'])->save();
            DomainOperation::query()->create(['domain_id' => $domain->id, 'type' => 'transfer_in', 'status' => 'sent', 'sent_at' => now(), 'requested_by_user_id' => auth()->id(), 'payload' => ['order_item_id' => $item->id, 'transfer_id' => $transferId]]);
            $this->close($run, 'succeeded', null, null, $transferId === '' ? null : $transferId);
            $this->audit->record('domain_operation.transfer_in.sent', 'domain', (string) $domain->id, null, ['domain' => $domain->name, 'transfer_id' => $transferId], ['provider' => $provider, 'order_id' => $item->order_id], $item->customer_id);
        });
    }

    /** El dominio ya está en nuestra cuenta: se activa con su fecha real y el código se destruye. */
    private function arrive(object $item, ?ProviderAccount $account, array $info, string $mode): void
    {
        DB::transaction(function () use ($item, $account, $info, $mode): void {
            $service = Service::query()->lockForUpdate()->findOrFail($item->service_id);
            $domain = $this->ownDomain($item);
            $expires = empty($info['expires_at']) ? null : CarbonImmutable::parse($info['expires_at'])->startOfDay();
            $locked = max(0, app(SettingsReader::class)->int('domains.transfer_out.min_days_since_registration_or_transfer', 60));
            $domain->forceFill([
                'name' => $item->config['domain'], 'tld' => $item->config['tld'], 'provider_account_id' => $account?->id ?? $domain->provider_account_id, 'customer_id' => $item->customer_id, 'service_id' => $item->service_id, 'holder' => 'customer', 'status' => 'active', 'auto_renew' => false,
                'registry_expires_at' => $expires?->toDateString(), 'nameservers' => array_values((array) ($info['nameservers'] ?? $domain->nameservers ?? [])), 'lock' => (bool) ($info['locked'] ?? true),
                'last_transfer_at' => now(), 'transfer_locked_until' => now()->addDays($locked)->toDateString(), 'sync_mode' => $mode === 'manual' ? 'manual' : 'api', 'last_synced_at' => $mode === 'manual' ? null : now(),
            ])->save();
            if ($expires !== null) {
                // El tiempo que el dominio ya traía sigue siendo del cliente: la próxima factura sale con la fecha real.
                $service->forceFill(['commercial_due_date' => $expires->toDateString()])->save();
            }
            if ($service->status === 'pending') {
                $this->lifecycle->transition($service, 'activate', 'Dominio trasladado', null, 'order');
            }
            DomainOperation::query()->where('domain_id', $domain->id)->where('type', 'transfer_in')->where('status', 'sent')->get()->each(fn (DomainOperation $o) => $o->forceFill(['status' => 'completed', 'completed_at' => now()])->save());
            app(VaultService::class)->destroy((string) ($item->config['secret_id'] ?? ''));
            $this->audit->record('domain.transferred_in', 'domain', (string) $domain->id, null, $domain->refresh()->attributesToArray(), ['provider' => $mode, 'order_id' => $item->order_id], $item->customer_id);
            if ($expires === null) {
                $this->task($item, 'Revisar el dominio recién trasladado '.$domain->name, 'El registrador no informó el vencimiento: sincronice la cuenta.', 'medium');
            }
        });
    }

    private function failed(object $item, DomainOperation $operation, string $reason): void
    {
        DB::transaction(function () use ($item, $operation, $reason): void {
            $operation->forceFill(['status' => 'rejected', 'rejection_reason' => $reason])->save();
            $run = $this->lastRun((string) $item->id);
            $this->manual($item, (object) ['id' => $run->id, 'attempt' => $run->attempt, 'uncertain' => false], 'validation', $reason);
        });
    }

    private function ownDomain(object $item): Domain
    {
        $domain = Domain::query()->where('name', $item->config['domain'])->first();
        if ($domain !== null && $domain->customer_id !== null && ((string) $domain->customer_id !== (string) $item->customer_id || ($domain->service_id !== null && $domain->service_id !== $item->service_id && in_array($domain->status, ['active', 'pending_transfer'], true)))) {
            throw new ProblemException(409, 'domain_belongs_to_other', 'Ese dominio ya figura en el sistema con otro cliente u otro servicio.');
        }

        return $domain ?? new Domain;
    }

    private function code(object $item): ?string
    {
        return app(VaultService::class)->systemRead((string) ($item->config['secret_id'] ?? ''), 'Traslado de dominio');
    }

    private static function secretName(string $domain): string
    {
        return 'Código de traslado de '.$domain;
    }
}
