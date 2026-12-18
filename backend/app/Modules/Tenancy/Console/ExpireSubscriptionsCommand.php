<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo de vida de la suscripción SaaS del inquilino (W2 / RN-TEN-008 y RN-TEN-009).
 * En dos fases, idempotente (reejecutable), diaria:
 *   1) MORA: una cuenta `trial`/`active` con `saas_renewal_date` pasada y sin pago
 *      pasa a `past_due` (no se suspende aún; el panel sigue con aviso de mora).
 *   2) SUSPENSIÓN: una cuenta `past_due` con más de `tenancy.past_due_grace_days`
 *      días en mora pasa a `suspended`. El inquilino sigue entrando en SOLO LECTURA
 *      (pagar/exportar/ver/soporte); el middleware `tenant.not_suspended` responde 423
 *      a sus escrituras.
 * El pago real (pasarela) es externo; un pago validado reactiva la cuenta en el
 * listener ActivateTenantOnInvoicePaid. La verdad del estado es `tenant_accounts`
 * (W0); `organizations.saas_status` es espejo de 4 estados (sin `past_due`).
 */
final class ExpireSubscriptionsCommand extends Command
{
    protected $signature = 'tenancy:expire-subscriptions';

    protected $description = 'Marca mora y suspende inquilinos con la suscripción SaaS vencida';

    public function handle(AuditLogger $audit, CurrentOrganization $org, SettingsReader $settings): int
    {
        $pastDue = $this->markPastDue($audit, $org);
        $suspended = $this->suspendGraceElapsed($audit, $org, max(0, $settings->int('tenancy.past_due_grace_days', 7)));

        $this->info("En mora: {$pastDue} · Suspendidos: {$suspended}");

        return self::SUCCESS;
    }

    /** Fase 1: trial/active vencido → past_due (con evento). No suspende ni cierra sesiones. */
    private function markPastDue(AuditLogger $audit, CurrentOrganization $org): int
    {
        $today = now()->toDateString();
        $due = DB::table('organizations as o')
            ->join('tenant_accounts as ta', 'ta.tenant_organization_id', '=', 'o.id')
            ->where('o.is_operator', false)
            ->whereNotNull('o.saas_renewal_date')
            ->whereDate('o.saas_renewal_date', '<', $today)
            ->whereIn('ta.status', ['trial', 'active'])
            ->get(['o.id as org_id', 'o.name', 'ta.id as account_id', 'ta.organization_id as operator_id', 'ta.status as from_status']);

        foreach ($due as $t) {
            DB::transaction(function () use ($t, $audit, $org): void {
                DB::table('tenant_accounts')->where('id', $t->account_id)->update([
                    'status' => 'past_due',
                    'past_due_since' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('tenant_lifecycle_events')->insert([
                    'organization_id' => $t->operator_id,
                    'tenant_account_id' => $t->account_id,
                    'from_status' => $t->from_status,
                    'to_status' => 'past_due',
                    'reason' => 'Vencimiento sin pago',
                    'actor_type' => 'system',
                    'created_at' => now(),
                ]);
                $org->set($t->org_id);
                $audit->record('tenant.past_due', 'organization', $t->org_id, null, ['status' => 'past_due']);
            });
            $this->line("Inquilino en mora: {$t->name}");
        }

        return $due->count();
    }

    /** Fase 2: past_due con la gracia cumplida → suspended (solo lectura; el 423 bloquea escrituras). */
    private function suspendGraceElapsed(AuditLogger $audit, CurrentOrganization $org, int $graceDays): int
    {
        $cutoff = now()->subDays($graceDays);
        $overdue = DB::table('organizations as o')
            ->join('tenant_accounts as ta', 'ta.tenant_organization_id', '=', 'o.id')
            ->where('o.is_operator', false)
            ->where('ta.status', 'past_due')
            ->whereNotNull('ta.past_due_since')
            ->where('ta.past_due_since', '<=', $cutoff)
            ->get(['o.id as org_id', 'o.name', 'ta.id as account_id', 'ta.organization_id as operator_id']);

        foreach ($overdue as $t) {
            DB::transaction(function () use ($t, $audit, $org): void {
                DB::table('organizations')->where('id', $t->org_id)
                    ->update(['status' => 'suspended', 'saas_status' => 'suspended', 'updated_at' => now()]);
                DB::table('tenant_accounts')->where('id', $t->account_id)
                    ->update(['status' => 'suspended', 'suspended_at' => now(), 'updated_at' => now()]);
                DB::table('tenant_lifecycle_events')->insert([
                    'organization_id' => $t->operator_id,
                    'tenant_account_id' => $t->account_id,
                    'from_status' => 'past_due',
                    'to_status' => 'suspended',
                    'reason' => 'Mora sin pago tras la gracia',
                    'actor_type' => 'system',
                    'created_at' => now(),
                ]);
                // No se revocan las sesiones: un inquilino suspendido sigue entrando en
                // SOLO LECTURA para pagar/exportar/ver/soporte; el middleware 423 bloquea
                // sus escrituras (RN-TEN-009).
                $org->set($t->org_id);
                $audit->record('tenant.subscription_expired', 'organization', $t->org_id, null, ['status' => 'suspended']);
            });
            $this->line("Inquilino suspendido por mora: {$t->name}");
        }

        return $overdue->count();
    }
}
