<?php

declare(strict_types=1);

namespace App\Modules\Domains\Services;

use App\Modules\Domains\Events\DomainOperationApproved;
use App\Modules\Domains\Events\DomainOperationCancelled;
use App\Modules\Domains\Events\DomainOperationCompleted;
use App\Modules\Domains\Events\DomainOperationConfirmed;
use App\Modules\Domains\Events\DomainOperationInReview;
use App\Modules\Domains\Events\DomainOperationRejected;
use App\Modules\Domains\Events\DomainOperationRequested;
use App\Modules\Domains\Events\DomainOperationSent;
use App\Modules\Domains\Mail\DomainOperationConfirmMail;
use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainContact;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Domains\Models\TldRule;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Tenancy\Support\TenantDomainHostResolver;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Máquina de estados de domain_operations (docs/03 §13) y reglas RN-DOM-002..012.
 * Cada transición valida estado + permiso (en la ruta) + audita + emite evento de
 * dominio; nunca se escribe `status` fuera de `transition()`.
 */
final class DomainOperationService
{
    /** Tipos que exigen confirmación por correo del titular antes de enviarse (RN-DOM-002). */
    private const NEEDS_CONFIRMATION = ['contact_change', 'nameserver_change', 'owner_change', 'transfer_out'];

    /** Tipos que tras confirmar pasan por revisión de soporte (RN-DOM-003). */
    private const NEEDS_REVIEW = ['owner_change', 'transfer_out'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SettingsResolver $settings,
        private readonly RegistrarSyncService $registrar,
        private readonly TaskService $tasks,
        private readonly CurrentOrganization $org,
    ) {}

    /**
     * Crea una operación. `$fromPortal` aplica las restricciones del cliente
     * (tld_rules e interruptor de DNS). Idempotente por (organization_id, key).
     */
    public function request(Domain $domain, string $type, array $payload, ?string $idempotencyKey, bool $fromPortal, ?string $userId, ?string $contactId): DomainOperation
    {
        if ($idempotencyKey !== null) {
            $existing = DomainOperation::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        if ($fromPortal) {
            $this->assertPortalAllowed($domain, $type);
        }
        if ($type === 'transfer_out') {
            $this->assertTransferOutWindow($domain);
        }

        return DB::transaction(function () use ($domain, $type, $payload, $idempotencyKey, $userId, $contactId, $fromPortal): DomainOperation {
            $needsConfirmation = in_array($type, self::NEEDS_CONFIRMATION, true);
            $token = null;
            $attrs = [
                'organization_id' => $this->org->id(),
                'domain_id' => $domain->id,
                'type' => $type,
                'status' => $type === 'transfer_in' ? 'sent' : 'requested',
                'requested_by_user_id' => $userId,
                'requested_by_contact_id' => $contactId,
                'payload' => $payload,
                'idempotency_key' => $idempotencyKey,
            ];

            if ($type === 'transfer_in') {
                $attrs['sent_at'] = now();
            } elseif ($needsConfirmation) {
                $token = bin2hex(random_bytes(32));
                $attrs['confirmation_token_hash'] = hash('sha256', $token);
                $attrs['confirmation_expires_at'] = now()->addHours($this->confirmationTtlHours());
            }

            $op = new DomainOperation($attrs);
            $op->save();

            $this->audit->record('domain_operation.requested', 'domain_operation', $op->id, null, $op->attributesToArray(), ['type' => $type, 'from_portal' => $fromPortal], $domain->customer_id);
            DomainOperationRequested::dispatch($op->organization_id, $op->id, $op->domain_id, $op->type);

            if ($type === 'transfer_in') {
                DomainOperationSent::dispatch($op->organization_id, $op->id, $op->domain_id, $op->type);
            } elseif ($type === 'renewal') {
                $this->openAssistedTask($op, $domain, 'Renovación de dominio: generar y cobrar la factura y ejecutar con el registrador.');
            } elseif ($token !== null) {
                $this->sendConfirmationEmail($op, $domain, $token);
            }

            return $op->refresh();
        });
    }

    /** Confirmación por correo (endpoint público): token de un solo uso. */
    public function confirm(string $token, string $decision): DomainOperation
    {
        $hash = hash('sha256', $token);
        // Endpoint público: sin sesión no hay organización fijada. El token (64 hex) es
        // suficientemente único; se busca sin el scope y se fija la organización de la operación.
        $op = DomainOperation::query()->withoutGlobalScope('organization')->where('confirmation_token_hash', $hash)->first();
        if ($op === null) {
            throw new ProblemException(404, 'confirmation_not_found', 'El enlace de confirmación no es válido.');
        }
        $this->org->set($op->organization_id);
        if ($op->status !== 'requested') {
            // Ya consumido o anulado: idempotente, devolvemos el estado actual.
            return $op;
        }
        if ($op->confirmation_expires_at !== null && $op->confirmation_expires_at->isPast()) {
            return $this->transition($op, $op->version, ['requested'], 'cancelled', ['confirmation_token_hash' => null, 'rejection_reason' => 'El enlace de confirmación venció.'], 'domain_operation.expired', DomainOperationCancelled::class);
        }
        if ($decision === 'deny') {
            return $this->transition($op, $op->version, ['requested'], 'cancelled', ['confirmation_token_hash' => null, 'rejection_reason' => 'El titular rechazó la operación.'], 'domain_operation.denied', DomainOperationCancelled::class);
        }

        $op = $this->transition($op, $op->version, ['requested'], 'email_confirmed', ['confirmation_token_hash' => null, 'email_confirmed_at' => now()], 'domain_operation.confirmed', DomainOperationConfirmed::class);

        return $this->advanceAfterConfirm($op);
    }

    /** Soporte aprueba una operación en revisión (in_review → sent). */
    public function approve(DomainOperation $op, int $version): DomainOperation
    {
        if (! in_array($op->type, self::NEEDS_REVIEW, true)) {
            throw ProblemException::validation(['status' => ['Esta operación no requiere aprobación.']]);
        }
        $domain = $op->domain()->firstOrFail();
        if ($op->type === 'transfer_out') {
            $this->assertNoOverdueInvoices($domain);
        }

        $op = $this->transition($op, $version, ['in_review'], 'sent', ['reviewed_by' => Auth::id(), 'reviewed_at' => now(), 'sent_at' => now()], 'domain_operation.approved', DomainOperationApproved::class);

        // Sin API de transferencia/titular (conectores en solo lectura, regla 11): el desbloqueo
        // y la entrega del código los hace soporte desde la tarea asistida (RN-DOM-008).
        $this->openAssistedTask($op, $domain, $op->type === 'transfer_out'
            ? 'Transferencia de salida aprobada: obtén el código de autorización (EPP) del registrador y entrégalo al cliente por enlace de un solo uso.'
            : 'Cambio de titular aprobado: tramita el cambio con el registrador según sus requisitos.');
        DomainOperationSent::dispatch($op->organization_id, $op->id, $op->domain_id, $op->type);

        return $op;
    }

    /** Completar (sent → completed), tras confirmación del registrador o tarea manual. */
    public function complete(DomainOperation $op, int $version): DomainOperation
    {
        return $this->transition($op, $version, ['sent'], 'completed', ['completed_at' => now()], 'domain_operation.completed', DomainOperationCompleted::class);
    }

    /** Rechazar (in_review o sent → rejected) con motivo. */
    public function reject(DomainOperation $op, int $version, string $reason): DomainOperation
    {
        return $this->transition($op, $version, ['in_review', 'sent'], 'rejected', ['rejection_reason' => $reason, 'reviewed_by' => Auth::id(), 'reviewed_at' => now()], 'domain_operation.rejected', DomainOperationRejected::class);
    }

    /** Anular una operación aún no enviada (requested/email_confirmed/in_review → cancelled). */
    public function cancel(DomainOperation $op, int $version, ?string $reason): DomainOperation
    {
        $extra = ['confirmation_token_hash' => null];
        if ($reason !== null && $reason !== '') {
            $extra['rejection_reason'] = $reason;
        }

        return $this->transition($op, $version, ['requested', 'email_confirmed', 'in_review'], 'cancelled', $extra, 'domain_operation.cancelled', DomainOperationCancelled::class);
    }

    /** Tras confirmar: contactos/DNS → sent (con conector o tarea); titular/transferencia → in_review. */
    private function advanceAfterConfirm(DomainOperation $op): DomainOperation
    {
        $domain = $op->domain()->firstOrFail();

        if (in_array($op->type, self::NEEDS_REVIEW, true)) {
            $op = $this->transition($op, $op->version, ['email_confirmed'], 'in_review', [], 'domain_operation.in_review', DomainOperationInReview::class);
            $this->openReviewTask($op, $domain);

            return $op;
        }

        // contact_change | nameserver_change → enviar
        $op = $this->transition($op, $op->version, ['email_confirmed'], 'sent', ['sent_at' => now()], 'domain_operation.sent', DomainOperationSent::class);

        if ($op->type === 'nameserver_change') {
            $ns = $op->payload['nameservers'] ?? null;
            $result = $this->registrar->applyNameservers($domain, is_array($ns) ? $ns : null);
            if (($result['ok'] ?? false) === true) {
                return $this->complete($op, $op->version);
            }
        }
        // Sin API para contactos (o DNS falló): tarea asistida.
        $this->openAssistedTask($op, $domain, $op->type === 'contact_change'
            ? 'Cambio de contactos del dominio confirmado: aplícalo con el registrador.'
            : 'Cambio de servidores DNS confirmado: aplícalo con el registrador.');

        return $op;
    }

    /** Helper de transición: bloqueo, guardia de versión, validación de estado, auditoría y evento. */
    private function transition(DomainOperation $op, int $version, array $from, string $to, array $state, string $action, string $event, array $metadata = []): DomainOperation
    {
        return DB::transaction(function () use ($op, $version, $from, $to, $state, $action, $event, $metadata): DomainOperation {
            $fresh = DomainOperation::query()->lockForUpdate()->findOrFail($op->id);
            VersionGuard::check($fresh, $version);
            if (! in_array($fresh->status, $from, true)) {
                throw ProblemException::validation(['status' => ["No se puede pasar de {$fresh->status} a {$to}."]]);
            }
            $before = $fresh->attributesToArray();
            $fresh->forceFill(['status' => $to] + $state)->save();
            $after = $fresh->refresh()->attributesToArray();
            $this->audit->record($action, 'domain_operation', $fresh->id, $before, $after, $metadata, $fresh->domain?->customer_id);
            $event::dispatch($fresh->organization_id, $fresh->id, $fresh->domain_id, $fresh->type);

            return $fresh;
        });
    }

    /* ---------- Validaciones de negocio ---------- */

    private function assertPortalAllowed(Domain $domain, string $type): void
    {
        if ($type === 'nameserver_change' && $this->settings->get('portal.actions.dns_change.enabled', ['customer' => $domain->customer_id]) !== true) {
            throw new ProblemException(403, 'dns_change_disabled', 'El cambio de servidores DNS no está habilitado para tu cuenta.');
        }
        if ($type === 'renewal') {
            return; // la renovación no depende de tld_rules
        }

        $rule = $this->tldRule($domain);
        $allowed = $rule !== null
            && $rule->customer_operations_enabled
            && match ($type) {
                'contact_change' => $rule->allows_contact_change,
                'owner_change' => $rule->allows_owner_change,
                'transfer_out' => $rule->allows_transfer_out,
                default => true,
            };
        if (! $allowed) {
            throw new ProblemException(422, 'operation_not_available', 'Esta operación no está disponible para la extensión de tu dominio. Escríbenos a soporte.');
        }
    }

    private function assertTransferOutWindow(Domain $domain): void
    {
        if ($domain->transfer_locked_until !== null && now()->lt($domain->transfer_locked_until)) {
            throw new ProblemException(422, 'transfer_locked', 'El dominio está dentro del periodo de bloqueo para transferencias.');
        }
        $base = $domain->last_transfer_at ?? $domain->registered_at;
        if ($base === null) {
            return;
        }
        $rule = $this->tldRule($domain);
        $days = $rule?->transfer_lock_days_after_register
            ?? (int) ($this->settings->get('domains.transfer_out.min_days_since_registration_or_transfer') ?? 60);
        if (now()->lt($base->copy()->addDays($days))) {
            throw new ProblemException(422, 'transfer_locked', 'El dominio aún no cumple el plazo mínimo para transferirse.');
        }
    }

    private function assertNoOverdueInvoices(Domain $domain): void
    {
        if ($domain->customer_id === null) {
            return;
        }
        $overdue = DB::table('invoices')
            ->where('organization_id', $domain->organization_id)
            ->where('customer_id', $domain->customer_id)
            ->where('status', 'overdue')
            ->exists();
        if ($overdue) {
            throw ProblemException::validation(['status' => ['El cliente tiene facturas vencidas; no se puede entregar el código de transferencia.']]);
        }
    }

    private function tldRule(Domain $domain): ?TldRule
    {
        return TldRule::query()->where('tld', $domain->tld)->first();
    }

    private function confirmationTtlHours(): int
    {
        $ttl = $this->settings->get('domains.confirmation_link_ttl_hours');
        if ($ttl === null) {
            throw new ProblemException(500, 'config_missing', 'Falta configurar la vigencia del enlace de confirmación.');
        }

        return (int) $ttl;
    }

    /* ---------- Correo y tareas ---------- */

    private function sendConfirmationEmail(DomainOperation $op, Domain $domain, string $token): void
    {
        $contact = DomainContact::query()->where('domain_id', $domain->id)
            ->orderByRaw("case role when 'registrant' then 0 when 'admin' then 1 else 2 end")
            ->first();
        if ($contact === null) {
            // Sin contacto: no se puede confirmar por correo; queda como tarea asistida.
            $this->openAssistedTask($op, $domain, 'Operación de dominio sin contacto de titular: confírmala manualmente con el cliente.');

            return;
        }
        Mail::to($contact->email)->queue(new DomainOperationConfirmMail(
            organizationId: $op->organization_id,
            domainName: $domain->name,
            operationType: $op->type,
            recipientName: $contact->name,
            url: $this->confirmUrl($op->organization_id, $token),
            expiresInHours: $this->confirmationTtlHours(),
        ));
    }

    /** URL de la página de confirmación en el portal (dominio propio del inquilino si lo tiene, W6). */
    private function confirmUrl(string $organizationId, string $token): string
    {
        $host = TenantDomainHostResolver::activePortalHostForOrganization($organizationId);
        $base = $host !== null ? "https://{$host}" : (string) config('hub.portal.url');

        return rtrim($base, '/').'/#/confirmar-dominio?token='.urlencode($token);
    }

    private function openReviewTask(DomainOperation $op, Domain $domain): void
    {
        $this->openAssistedTask($op, $domain, $op->type === 'transfer_out'
            ? 'Revisar transferencia de salida: verifica identidad y que no haya facturas vencidas, luego aprueba o rechaza.'
            : 'Revisar cambio de titular: verifica los requisitos de la extensión, luego aprueba o rechaza.');
    }

    private function openAssistedTask(DomainOperation $op, Domain $domain, string $description): void
    {
        $data = ['title' => "Operación de dominio: {$domain->name}", 'description' => $description];
        if ($domain->service_id !== null) {
            $data['service_id'] = $domain->service_id;
        }
        $task = $this->tasks->create($data);
        $task->forceFill(['source_type' => 'domain_operation', 'source_id' => (string) $op->id])->save();
        $op->forceFill(['task_id' => $task->id])->save();
    }
}
