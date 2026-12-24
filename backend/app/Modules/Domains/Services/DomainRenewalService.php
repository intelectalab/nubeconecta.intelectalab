<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Contracts\RegistrarGateway;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Providers\Models\ProviderAccount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Renovación pedida por el operador (POST /admin/domains/{id}/renew).
 *
 * Con un registrador conectable por API la compra se hace allí y la fecha solo cambia si el registrador
 * la confirma (RN-DOM-001). Renovar se cobra: antes de pedirla se consulta la fecha real, y un intento sin
 * respuesta queda `sent` para comprobarlo en el siguiente, en vez de comprar dos veces. Sin conector
 * (registrador manual) solo se registra una renovación que el operador ya hizo fuera del sistema.
 */
final class DomainRenewalService
{
    /** Segundos durante los que un intento `sent` se considera todavía en curso. */
    private const IN_FLIGHT_SECONDS = 120;

    public function __construct(
        private readonly DomainService $domains,
        private readonly RegistrarSyncService $registrar,
        private readonly RegistrarConnectorFactory $factory,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{domain: Domain, mode: 'registrar'|'manual'} */
    public function renew(Domain $domain, int $years, int $version): array
    {
        $account = $domain->provider_account_id ? ProviderAccount::query()->find($domain->provider_account_id) : null;
        if ($account === null || ! $this->factory->supports((string) $account->connector)) {
            return ['domain' => $this->domains->renew($domain, $years, $version), 'mode' => 'manual'];
        }

        VersionGuard::check($domain, $version);
        if (! $account->write_enabled) {
            throw new ProblemException(409, 'registrar_write_disabled', 'La cuenta del registrador está en solo lectura. Active la escritura en Servicios externos o renueve directamente en el registrador; la fecha se actualizará al sincronizar.');
        }
        $connector = $this->registrar->connectorFor($account);
        if (! $connector->isConfigured()) {
            throw new ProblemException(409, 'registrar_not_configured', 'Faltan las credenciales del registrador en Servicios externos.');
        }
        $this->assertRenewalPaid($domain);

        $operation = $this->claim($domain, $years, $version);
        $domain->refresh();

        $current = $this->registryDate($connector, $domain);
        if ($current === null) {
            // Aún no se compró nada en este intento; si venía de otro sin respuesta, sigue pendiente de comprobar.
            if ($operation->wasRecentlyCreated) {
                $this->reject($operation, 'No se pudo consultar la fecha real antes de renovar.');
            }
            throw ProblemException::badRequest('No se pudo consultar el dominio en el registrador. No se cambió la fecha. Inténtelo de nuevo en unos minutos.');
        }
        if ($this->isLater($current, $domain)) {
            $this->applyRegistryDate($domain, $current, $connector->provider());
            if (! $operation->wasRecentlyCreated) {
                return $this->complete($operation, $domain); // el intento anterior sí se había completado
            }
            $this->reject($operation, 'El registrador ya tenía una fecha posterior.');
            throw new ProblemException(409, 'registry_date_changed', 'En el registrador el dominio ya vence el '.$current->format('d/m/Y').'. Se actualizó la fecha y no se compró otra renovación.');
        }

        $before = $domain->registry_expires_at?->copy();
        $result = $this->registrar->renewDomain($domain, $years);
        $confirmed = $this->registryDate($connector, $domain);

        if ($result['ok'] ?? false) {
            // La fecha que manda es la del registrador, no el cálculo local.
            if ($confirmed !== null && ($before === null || $confirmed->gt($before)) && ! $confirmed->isSameDay($domain->registry_expires_at)) {
                $domain->forceFill(['registry_expires_at' => $confirmed->toDateString()])->save();
            }

            return $this->complete($operation, $domain);
        }
        if ($confirmed !== null && $this->isLater($confirmed, $domain)) {
            $this->applyRegistryDate($domain, $confirmed, $connector->provider()); // respondió con error, pero sí renovó

            return $this->complete($operation, $domain);
        }
        if ($confirmed === null) {
            throw ProblemException::badRequest('No se pudo confirmar la renovación con el registrador. No se cambió la fecha. Al volver a intentarlo se comprobará primero si ya se realizó, para no pagarla dos veces.');
        }
        $error = (string) ($result['error'] ?? 'El registrador rechazó la renovación.');
        $this->reject($operation, $error);
        throw ProblemException::badRequest($error.' No se cambió la fecha de vencimiento.');
    }

    /** RN-DOM-012: con una factura abierta del servicio no se compra la renovación. */
    private function assertRenewalPaid(Domain $domain): void
    {
        if ($domain->service_id === null) {
            return;
        }
        $open = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.organization_id', $domain->organization_id)->where('invoice_items.service_id', $domain->service_id)
            ->whereIn('invoices.status', ['draft', 'issued', 'partially_paid', 'overdue'])->exists();
        if ($open) {
            throw new ProblemException(409, 'renewal_unpaid', 'El servicio de este dominio tiene una factura sin pagar. Registre y valide el pago antes de renovar.');
        }
    }

    /** Reserva el intento: dos clics, o dos personas, no compran dos veces. */
    private function claim(Domain $domain, int $years, int $version): DomainOperation
    {
        return DB::transaction(function () use ($domain, $years, $version): DomainOperation {
            $locked = Domain::query()->lockForUpdate()->findOrFail($domain->id);
            VersionGuard::check($locked, $version);
            $key = 'renew:'.$locked->id.':'.($locked->registry_expires_at?->toDateString() ?? 'none');
            $pending = DomainOperation::query()->where('idempotency_key', $key)->first();
            if ($pending !== null) {
                if ($pending->sent_at?->gt(now()->subSeconds(self::IN_FLIGHT_SECONDS))) {
                    throw new ProblemException(409, 'renewal_in_progress', 'Ya hay una renovación de este dominio en curso. Espere dos minutos antes de volver a intentarlo.');
                }
                $pending->forceFill(['sent_at' => now()])->save();

                return $pending;
            }

            return DomainOperation::query()->create([
                'domain_id' => $locked->id, 'type' => 'renewal', 'status' => 'sent', 'sent_at' => now(), 'requested_by_user_id' => auth()->id(),
                'idempotency_key' => $key, 'payload' => ['reason' => 'operator', 'years' => $years, 'real_due' => $locked->registry_expires_at?->toDateString()],
            ]);
        });
    }

    private function registryDate(RegistrarGateway $connector, Domain $domain): ?Carbon
    {
        $info = $connector->getDomain((string) $domain->name);

        return ($info['ok'] ?? false) && ! empty($info['expires_at']) ? Carbon::parse($info['expires_at'])->startOfDay() : null;
    }

    private function isLater(Carbon $date, Domain $domain): bool
    {
        // Un día de margen: el registrador informa en su zona horaria. Sin fecha local se guarda primero la
        // real y no se compra: sin ella no se podría comprobar luego un intento sin respuesta.
        return $domain->registry_expires_at === null || $date->gt($domain->registry_expires_at->copy()->startOfDay()->addDay());
    }

    private function applyRegistryDate(Domain $domain, Carbon $date, string $provider): void
    {
        $before = ['registry_expires_at' => $domain->registry_expires_at?->toDateString()];
        $domain->forceFill(['registry_expires_at' => $date->toDateString(), 'last_synced_at' => now(), 'sync_mode' => 'api'])->save();
        $this->audit->record('domain.synced', 'domain', (string) $domain->id, $before, ['registry_expires_at' => $date->toDateString()], ['provider' => $provider], $domain->customer_id);
    }

    /** @return array{domain: Domain, mode: 'registrar'} */
    private function complete(DomainOperation $operation, Domain $domain): array
    {
        if (in_array($domain->status, ['expired', 'redemption'], true) && ! $domain->registry_expires_at?->isPast()) {
            $domain->forceFill(['status' => 'active'])->save();
        }
        $operation->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        $this->audit->record('domain_operation.renewal.completed', 'domain_operation', (string) $operation->id, null, ['mode' => 'api', 'expires_at' => $domain->registry_expires_at?->toDateString()], ['reason' => 'operator'], $domain->customer_id);

        return ['domain' => $this->domains->loaded($domain->refresh()), 'mode' => 'registrar'];
    }

    /** Intento cerrado sin compra: libera la clave para poder repetirlo. */
    private function reject(DomainOperation $operation, string $reason): void
    {
        $operation->forceFill(['status' => 'rejected', 'rejection_reason' => $reason, 'idempotency_key' => null])->save();
        $this->audit->record('domain_operation.renewal.rejected', 'domain_operation', (string) $operation->id, null, ['reason' => $reason]);
    }
}
