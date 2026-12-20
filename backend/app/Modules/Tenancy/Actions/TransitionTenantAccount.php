<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Events\TenantActivated;
use App\Modules\Tenancy\Events\TenantCancelled;
use App\Modules\Tenancy\Events\TenantClosed;
use App\Modules\Tenancy\Events\TenantMarkedPastDue;
use App\Modules\Tenancy\Events\TenantStatusChanged;
use App\Modules\Tenancy\Events\TenantSuspended;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantLifecycleEvent;
use App\Modules\Tenancy\Support\TenantStatefulDomains;
use App\Shared\Audit\AuditLogger;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;

/**
 * ÚNICA vía para cambiar `tenant_accounts.status` (regla 8, docs/03 §32).
 * Valida la transición, fija los timestamps que exigen los CHECK, deja la fila
 * de solo inserción en `tenant_lifecycle_events` (RN-TEN-016), refleja el estado
 * en el espejo `organizations.status/saas_status`, audita y despacha el evento.
 * `tenant_accounts` es la fuente de verdad; el espejo solo sirve a lectores
 * antiguos (EnsureTenantNotSuspended, resumen del panel).
 */
final class TransitionTenantAccount
{
    /** desde → hacia permitidos (docs/03 §32). `closed` es final. */
    public const TRANSITIONS = [
        'trial' => ['active', 'past_due', 'cancelled'],
        'active' => ['past_due', 'cancelled'],
        'past_due' => ['active', 'suspended', 'cancelled'],
        'suspended' => ['active', 'cancelled'],
        'cancelled' => ['closed'],
        'closed' => [],
    ];

    /** Espejo en organizations.saas_status (solo admite 4 valores). */
    private const SAAS_STATUS_MIRROR = [
        'trial' => 'trial', 'active' => 'active', 'past_due' => 'active',
        'suspended' => 'suspended', 'cancelled' => 'cancelled', 'closed' => 'cancelled',
    ];

    private const EVENTS = [
        'active' => TenantActivated::class,
        'past_due' => TenantMarkedPastDue::class,
        'suspended' => TenantSuspended::class,
        'cancelled' => TenantCancelled::class,
        'closed' => TenantClosed::class,
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SettingsReader $settings,
    ) {}

    /**
     * @param  array{reason?:?string, actor_type?:string}  $context  actor_type: system|operator|tenant
     */
    public function __invoke(TenantAccount $account, string $to, array $context = []): TenantAccount
    {
        $reason = isset($context['reason']) && $context['reason'] !== '' ? (string) $context['reason'] : null;
        $actorType = $this->actorType((string) ($context['actor_type'] ?? 'system'));

        /** @var TenantStatusChanged $event */
        $event = DB::transaction(function () use ($account, $to, $reason, $actorType): TenantStatusChanged {
            // Relee con bloqueo para no pisar una transición concurrente.
            $locked = TenantAccount::query()->withoutGlobalScope('organization')->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $from = (string) $locked->status;

            if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                throw InvalidTenantTransition::between($from, $to);
            }

            // docs/03 §32: el cierre exige la exportación generada; sin ella no se purga (RN-TEN-010).
            if ($to === 'closed' && $locked->data_export_file_id === null) {
                throw InvalidTenantTransition::missingExport();
            }

            $now = now();
            $locked->status = $to;
            match ($to) {
                'active' => $this->fillActive($locked, $now),
                'past_due' => $this->fillPastDue($locked, $now),
                'suspended' => $locked->suspended_at = $now,
                'cancelled' => $this->fillCancelled($locked, $now, $reason),
                'closed' => $this->fillClosed($locked, $now),
            };
            $locked->save();

            $lifecycle = new TenantLifecycleEvent;
            $lifecycle->forceFill([
                'organization_id' => $locked->organization_id,
                'tenant_account_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason,
                'actor_type' => $actorType,
            ])->save();

            $this->syncOrganizationMirror($locked->tenant_organization_id, $to);

            $this->audit->record(
                'tenant.'.$to, 'tenant_account', $locked->id,
                ['status' => $from], ['status' => $to],
                ['reason' => $reason, 'actor_type' => $actorType],
                null, null, $locked->organization_id,
            );

            $account->setRawAttributes($locked->getAttributes(), true);

            $class = self::EVENTS[$to];

            return new $class($locked->id, $locked->organization_id, $locked->tenant_organization_id, $from, $to, $reason, $actorType);
        });

        // Suspender/cancelar/cerrar (o reactivar) cambia organizations.status: el conjunto de
        // hosts con sesión debe reflejarlo ya, no 60 s después. Tras el commit para no recachear lo viejo.
        TenantStatefulDomains::forget();

        event($event);

        return $account;
    }

    /**
     * Refleja el estado en la organización inquilina (espejo). Público para el
     * caso heredado de un inquilino sin cuenta canónica todavía.
     */
    public function syncOrganizationMirror(?string $tenantOrganizationId, string $to): void
    {
        if ($tenantOrganizationId === null) {
            return;
        }
        Organization::query()->withoutGlobalScope('organization')->whereKey($tenantOrganizationId)->update([
            'saas_status' => self::SAAS_STATUS_MIRROR[$to],
            // Suspendida, cancelada y cerrada quedan en solo lectura (423 en escrituras).
            'status' => in_array($to, ['suspended', 'cancelled', 'closed'], true) ? 'suspended' : 'active',
            'updated_at' => now(),
        ]);
    }

    private function actorType(string $actor): string
    {
        return match ($actor) {
            'operator', 'staff' => 'staff',
            'tenant' => 'tenant',
            default => 'system',
        };
    }

    private function fillActive(TenantAccount $a, \DateTimeInterface $now): void
    {
        $a->activated_at ??= $now;
        $a->past_due_since = null;
        $a->suspended_at = null;
        $a->cancel_at = null; // reactivar deshace una cancelación programada (H4)
    }

    private function fillPastDue(TenantAccount $a, \DateTimeInterface $now): void
    {
        $a->activated_at ??= $now;   // el CHECK exige activated_at en active y past_due
        $a->past_due_since = $now;
    }

    private function fillCancelled(TenantAccount $a, \DateTimeInterface $now, ?string $reason): void
    {
        $a->cancelled_at = $now;
        $a->cancellation_reason = $reason;
    }

    private function fillClosed(TenantAccount $a, \DateTimeInterface $now): void
    {
        $days = max(0, $this->settings->int('tenancy.offboarding.purge_after_days', 30));
        $a->closed_at = $now;
        $a->data_purge_after = now()->addDays($days)->toDateString();
    }
}
