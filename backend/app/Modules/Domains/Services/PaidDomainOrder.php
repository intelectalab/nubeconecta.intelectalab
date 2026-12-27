<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Services\ServiceLifecycle;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo común a registrar y trasladar un dominio ya PAGADO: ambas son compras reales. Cada intento se
 * reserva en `provisioning_runs` antes de llamar al registrador, nunca hay dos a la vez y lo que no
 * se resuelve solo queda como tarea para Soporte.
 */
abstract class PaidDomainOrder
{
    /** Valor de `order_items.config.kind` y de `provisioning_runs.operation`. */
    public const OPERATION = '';

    protected const KEY = '';

    protected const CAPABILITY = '';

    protected const PRICE = '';

    protected const TASK = '';

    protected const EVENT = '';

    /** Intentos automáticos cuando el registrador no responde; después decide una persona. */
    public const MAX_ATTEMPTS = 5;

    /** Mientras un intento es así de reciente se considera en curso. */
    protected const IN_FLIGHT_SECONDS = 180;

    public function __construct(
        protected readonly RegistrarSyncService $registrar,
        protected readonly RegistrarConnectorFactory $factory,
        protected readonly ServiceLifecycle $lifecycle,
        protected readonly TaskService $tasks,
        protected readonly AuditLogger $audit,
        protected readonly CurrentOrganization $organization,
    ) {}

    /** @return array{state: string, message: string} */
    abstract public function attempt(string $itemId, bool $byStaff = false): array;

    /** El personal lo hizo en el registrador y anota el vencimiento real. */
    abstract public function completeManually(string $itemId, string $expiresAt, ?string $accountId): void;

    /** Servicio que atiende esa línea del pedido: registro o traslado. */
    public static function for(string $itemId): self
    {
        $kind = DB::table('order_items')->where('id', $itemId)->value(DB::raw("config->>'kind'"));

        return app($kind === DomainTransferService::OPERATION ? DomainTransferService::class : DomainRegistrationService::class);
    }

    /**
     * Compras pagadas que se quedaron a medias: el trabajo se perdió, murió a mitad o agotó su espera.
     *
     * @return list<string> líneas de pedido de la organización en curso
     */
    public function stalled(): array
    {
        $rows = DB::select(<<<'SQL'
            select i.id
            from order_items i
            join orders o on o.id = i.order_id and o.payment_validated_at is not null and o.status <> 'cancelled'
            join services s on s.id = i.service_id and s.status = 'pending'
            left join lateral (select status, started_at, response from provisioning_runs r where r.organization_id = i.organization_id and r.idempotency_key = ? || i.id order by attempt desc limit 1) r on true
            where i.organization_id = ? and i.config->>'kind' = ? and (
                (r.status is null and o.payment_validated_at < now() - interval '15 minutes')
                or (r.status = 'running' and r.started_at < now() - interval '15 minutes')
                or (r.status = 'failed' and r.response->>'next' = 'retry' and r.started_at < now() - interval '4 hours'))
            order by i.created_at limit 200
            SQL, [static::KEY, $this->organization->id(), static::OPERATION]);

        return array_map(static fn (object $r): string => (string) $r->id, $rows);
    }

    /** Línea de dominio del pedido, dentro de la organización. */
    public function item(string $itemId): object
    {
        $item = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('order_items.organization_id', $this->organization->id())->where('order_items.id', $itemId)
            ->first(['order_items.id', 'order_items.order_id', 'order_items.service_id', 'order_items.config', 'order_items.currency', 'orders.customer_id', 'orders.number', 'orders.status as order_status', 'orders.payment_validated_at']);
        $config = $item === null ? [] : (json_decode((string) $item->config, true) ?: []);
        if ($item === null || ($config['kind'] ?? null) !== static::OPERATION) {
            throw ProblemException::notFound();
        }
        // RN-ORD-006: sin pago validado no hay compra en el registrador.
        if ($item->payment_validated_at === null || $item->order_status === 'cancelled' || $item->service_id === null) {
            throw new ProblemException(409, 'order_not_payable', 'El pedido no está pagado o fue anulado: no se hace nada con el dominio.');
        }
        $service = Service::query()->findOrFail($item->service_id);
        if ($service->status === 'cancelled' || $service->status === 'terminated') {
            throw new ProblemException(409, 'service_cancelled', 'El servicio de este dominio está anulado: no se hace nada con el dominio.');
        }
        $item->config = $config;

        return $item;
    }

    /** Cuenta de la empresa, activa, con escritura y con un conector que sepa registrar. */
    protected function accountFor(string $tld): ?ProviderAccount
    {
        $registrar = DB::table('domain_extensions')->where('organization_id', $this->organization->id())->where('tld', $tld)->where('is_active', true)->value('default_registrar_id');
        if ($registrar === null) {
            return null;
        }
        foreach (ProviderAccount::query()->where('provider_id', $registrar)->where('owner', 'company')->where('status', 'active')
            ->where('connector_enabled', true)->where('write_enabled', true)->orderBy('created_at')->get() as $account) {
            if ($this->factory->supports((string) $account->connector)) {
                $connector = $this->registrar->connectorFor($account);
                if ($connector->isConfigured() && in_array(static::CAPABILITY, $connector->capabilities(), true)) {
                    return $account;
                }
            }
        }

        return null;
    }

    /** No se compra a pérdida. Con monedas distintas no se compara: ese margen ya tiene su alerta (RN-DOM-013). */
    protected function costProblem(string $tld, string $providerId, object $item): ?string
    {
        $today = now()->toDateString();
        $cost = DB::table('domain_tld_prices')->where('organization_id', $this->organization->id())->where('tld', $tld)->where('provider_id', $providerId)
            ->where('operation', static::PRICE)->where('years', 1)->where('currency', trim((string) $item->currency))->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))->orderByDesc('effective_from')->first(['cost_minor', 'cost_currency']);

        return $cost !== null && trim((string) $cost->cost_currency) === trim((string) $item->currency) && (int) $cost->cost_minor > (int) ($item->config['paid_minor'] ?? 0)
            ? 'El costo del registrador supera lo que pagó el cliente. No se compró.' : null;
    }

    /** Reserva el intento. 'done' si ya está registrado; 'busy' si otro está en curso. */
    protected function claim(object $item, ?string $connector): object|string
    {
        return DB::transaction(function () use ($item, $connector): object|string {
            DB::table('order_items')->where('id', $item->id)->lockForUpdate()->first();
            $last = $this->lastRun($item->id);
            if ($last?->status === 'succeeded') {
                return 'done';
            }
            if ($last?->status === 'running') {
                if (CarbonImmutable::parse($last->started_at)->gt(now()->subSeconds(self::IN_FLIGHT_SECONDS))) {
                    return 'busy';
                }
                // El proceso murió a mitad: pudo haber comprado.
                DB::table('provisioning_runs')->where('id', $last->id)->update(['status' => 'failed', 'finished_at' => now(), 'error_class' => 'transient', 'last_error' => 'El intento se interrumpió.', 'response' => json_encode(['next' => 'retry', 'uncertain' => true]), 'updated_at' => now()]);
                $last->response = json_encode(['uncertain' => true]);
            }
            $id = (string) Str::uuid7();
            $key = $this->key($item->id);
            DB::table('provisioning_runs')->insert([
                'id' => $id, 'organization_id' => $this->organization->id(), 'order_id' => $item->order_id, 'order_item_id' => $item->id, 'service_id' => $item->service_id,
                'connector' => $connector, 'operation' => static::OPERATION, 'attempt' => ((int) ($last->attempt ?? 0)) + 1, 'idempotency_key' => $key, 'status' => 'running',
                'request' => json_encode(['domain' => $item->config['domain'], 'years' => 1]), 'started_at' => now(), 'created_by' => auth()->id(),
            ]);

            return (object) ['id' => $id, 'key' => $key, 'attempt' => ((int) ($last->attempt ?? 0)) + 1, 'uncertain' => (bool) (json_decode((string) ($last->response ?? ''), true)['uncertain'] ?? false)];
        });
    }

    protected function lastRun(string $itemId): ?object
    {
        return DB::table('provisioning_runs')->where('organization_id', $this->organization->id())->where('idempotency_key', $this->key($itemId))->orderByDesc('attempt')->first();
    }

    protected function key(string $itemId): string
    {
        return static::KEY.$itemId;
    }

    /** @return array{state: 'retry'|'manual', message: string} */
    protected function later(object $item, object $run, string $error): array
    {
        if ($run->attempt >= self::MAX_ATTEMPTS) {
            return $this->manual($item, $run, 'transient', $error.' Compruebe en el registrador si la orden llegó a entrar antes de repetirla.', true);
        }
        $this->close($run, 'failed', 'transient', $error, null, ['next' => 'retry', 'uncertain' => true]);

        return ['state' => 'retry', 'message' => $error];
    }

    /** @return array{state: 'manual', message: string} */
    protected function manual(object $item, object $run, string $class, string $reason, bool $uncertain = false): array
    {
        DB::transaction(function () use ($item, $run, $class, $reason, $uncertain): void {
            $this->close($run, 'failed', $class, $reason, null, ['next' => 'manual', 'uncertain' => $uncertain || $run->uncertain]);
            $this->task($item, static::TASK.' '.$item->config['domain'].' ('.$item->number.')', $reason.' El cliente ya pagó. Ábralo en Pedidos → '.$item->number.' para reintentar o para anotar que ya lo hizo a mano.', 'high');
            $this->audit->record(static::EVENT, 'order_item', (string) $item->id, null, ['domain' => $item->config['domain'], 'reason' => $reason], ['order_id' => $item->order_id], $item->customer_id);
        });

        return ['state' => 'manual', 'message' => $reason];
    }

    /** @param array<string, mixed> $response */
    protected function close(object $run, string $status, ?string $class, ?string $error, ?string $externalId = null, array $response = []): void
    {
        DB::table('provisioning_runs')->where('id', $run->id)->update([
            'status' => $status, 'finished_at' => now(), 'error_class' => $class, 'last_error' => $error, 'external_id' => $externalId, 'response' => json_encode((object) $response), 'updated_at' => now(),
        ]);
    }

    /** Una sola tarea abierta por título y línea: reintentar no llena la bandeja. */
    protected function task(object $item, string $title, string $description, string $priority): void
    {
        $open = DB::table('tasks')->where('organization_id', $this->organization->id())->where('source_type', 'domain_operation')->where('source_id', $item->id)->where('title', $title)->whereNotIn('status', ['done', 'cancelled'])->exists();
        if (! $open) {
            $task = $this->tasks->create(['title' => $title, 'description' => $description, 'priority' => $priority, 'customer_id' => $item->customer_id, 'service_id' => $item->service_id]);
            $task->forceFill(['source_type' => 'domain_operation', 'source_id' => $item->id])->save();
        }
    }
}
