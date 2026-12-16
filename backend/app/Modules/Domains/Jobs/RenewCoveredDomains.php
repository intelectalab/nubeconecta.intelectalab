<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Modules\Domains\Models\Domain;
use App\Modules\Domains\Models\DomainOperation;
use App\Modules\Domains\Services\RegistrarSyncService;
use App\Modules\Finance\Models\Cost;
use App\Modules\Finance\Models\CostAllocation;
use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * RenewCoveredDomains (RN-DOM-018): renueva solo los dominios cuya fecha comercial
 * (`services.commercial_due_date`) ya es posterior a la fecha real del registrador
 * (`domains.registry_expires_at`) — el cliente ya pagó ese periodo (fecha única o
 * dominio traído de otro proveedor). `domains.covered_renewal_days_before` días antes
 * de la fecha real crea UNA operación `renewal` (idempotente por idempotency_key),
 * la ejecuta por API (o deja tarea asistida sin API) y registra el costo del
 * registrador en el servicio, SIN factura al cliente. Si el servicio está suspendido
 * o cancelado no renueva y avisa a soporte. Solo procesa dominios cubiertos.
 */
final class RenewCoveredDomains implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** Estados de servicio que NO se renuevan (RN-DOM-018). */
    private const BLOCKING_STATES = ['suspended', 'cancelled', 'terminated'];

    private const SUPPORT_PERMISSION = 'domains.operation.approve';

    /** @return array{evaluated: int, renewed: int, manual: int, skipped_suspended: int, alerts: int} */
    public function handle(RegistrarSyncService $registrar, TaskService $tasks, UserNotifier $notifier, AuditLogger $audit, SettingsResolver $settings, CurrentOrganization $organization): array
    {
        $now = CarbonImmutable::now();
        $counts = ['evaluated' => 0, 'renewed' => 0, 'manual' => 0, 'skipped_suspended' => 0, 'alerts' => 0];

        // Dominios cubiertos: su servicio tiene fecha comercial posterior a la fecha real.
        $covered = Domain::query()
            ->join('services', 'services.id', '=', 'domains.service_id')
            ->whereNotNull('domains.registry_expires_at')
            ->whereNotNull('services.commercial_due_date')
            ->whereColumn('services.commercial_due_date', '>', 'domains.registry_expires_at')
            ->orderBy('domains.id')
            ->select('domains.*', 'services.status as svc_status', 'services.product_id as svc_product', 'services.id as svc_id')
            ->get();

        foreach ($covered as $domain) {
            $days = $this->daysBefore($settings, $domain->svc_product);
            $due = CarbonImmutable::parse($domain->registry_expires_at);
            if ($now->lessThan($due->subDays($days))) {
                continue; // aún fuera de la ventana de renovación
            }
            $counts['evaluated']++;
            // Fija la organización del dominio para que los modelos hijos (operación, costo,
            // tarea) y sus consultas queden correctamente scopeados. El job puede recorrer
            // varias organizaciones en una corrida.
            $organization->set((string) $domain->organization_id);

            if (in_array($domain->svc_status, self::BLOCKING_STATES, true)) {
                if ($this->alertSuspended($notifier, $audit, $domain, $due)) {
                    $counts['alerts']++;
                }
                $counts['skipped_suspended']++;
                continue;
            }

            $idempotencyKey = 'covered:'.$domain->id.':'.$due->format('Y-m-d');
            if (DomainOperation::query()->where('organization_id', $domain->organization_id)->where('idempotency_key', $idempotencyKey)->exists()) {
                continue; // reintento: ya hay una operación para este ciclo
            }

            $this->renewOne($registrar, $tasks, $audit, $domain, $idempotencyKey, $now, $due, $counts);
        }

        return $counts;
    }

    private function daysBefore(SettingsResolver $settings, ?string $productId): int
    {
        $context = $productId ? ['product' => $productId] : [];
        $value = (int) $settings->get('domains.covered_renewal_days_before', $context);

        return $value > 0 ? $value : 15;
    }

    private function renewOne(RegistrarSyncService $registrar, TaskService $tasks, AuditLogger $audit, Domain $domain, string $idempotencyKey, CarbonImmutable $now, CarbonImmutable $due, array &$counts): void
    {
        $operation = DomainOperation::create([
            'domain_id' => $domain->id,
            'type' => 'renewal',
            'status' => 'requested',
            'idempotency_key' => $idempotencyKey,
            'payload' => ['reason' => 'covered', 'years' => 1, 'real_due' => $due->toDateString()],
        ]);

        $result = $registrar->renewDomain($domain, 1);

        if ($result['ok'] ?? false) {
            $operation->forceFill(['status' => 'completed', 'sent_at' => $now, 'completed_at' => $now])->save();
            $this->recordCost($domain, (string) $domain->svc_id, $now);
            $audit->record('domain_operation.renewal.completed', 'domain_operation', (string) $operation->id, null,
                ['mode' => 'api', 'expires_at' => $result['expires_at'] ?? null], ['reason' => 'covered'], $domain->customer_id, ['type' => 'system'], (string) $domain->organization_id);
            $counts['renewed']++;

            return;
        }

        // Sin API (o fallo): tarea asistida para operaciones; la operación queda en `requested`.
        $task = $tasks->create([
            'title' => 'Renovar dominio '.$domain->name.' (cubierto por la fecha comercial)',
            'description' => ($result['error'] ?? 'Renovar manualmente con el registrador.')
                .' Fecha real: '.$due->toDateString().'. No se factura al cliente; registra el costo del registrador en el servicio.',
            'service_id' => $domain->svc_id,
            'due_at' => $due->toDateString(),
        ]);
        $task->forceFill(['source_type' => 'renewal', 'source_id' => (string) $operation->id])->save();

        $operation->forceFill(['task_id' => $task->id])->save();
        $audit->record('domain_operation.renewal.manual', 'domain_operation', (string) $operation->id, null,
            ['mode' => 'manual', 'task_id' => $task->id, 'error' => $result['error'] ?? null], ['reason' => 'covered'], $domain->customer_id, ['type' => 'system'], (string) $domain->organization_id);
        $counts['manual']++;
    }

    /**
     * Registra el costo del registrador en el servicio, sin factura al cliente. No
     * inventa un precio: arrastra el último costo de proveedor conocido del servicio;
     * si no hay, deja monto 0 para que la conciliación del extracto lo complete.
     */
    private function recordCost(Domain $domain, string $serviceId, CarbonImmutable $now): void
    {
        $last = CostAllocation::query()->where('service_id', $serviceId)->orderByDesc('created_at')->first();
        $amount = $last->amount_minor ?? 0;
        $currency = $last->cost_currency ?? 'USD';

        $cost = Cost::create([
            'kind' => 'provider_recurring',
            'provider_account_id' => $domain->provider_account_id,
            'period_month' => $now->startOfMonth()->toDateString(),
            'amount_minor' => $amount,
            'cost_currency' => $currency,
            'allocation_method' => 'manual',
            'description' => 'Renovación interna del dominio '.$domain->name.' (RN-DOM-018)',
        ]);

        CostAllocation::create([
            'cost_id' => $cost->id,
            'service_id' => $serviceId,
            'share_percent' => 100,
            'amount_minor' => $amount,
            'cost_currency' => $currency,
        ]);
    }

    /** Avisa a soporte una sola vez por ciclo que un dominio cubierto no se renovó por el estado del servicio. */
    private function alertSuspended(UserNotifier $notifier, AuditLogger $audit, Domain $domain, CarbonImmutable $due): bool
    {
        $already = DB::table('audit_events')
            ->where('organization_id', $domain->organization_id)
            ->where('action', 'domain.covered_renewal_skipped')
            ->where('entity_id', (string) $domain->id)
            ->where('metadata->real_due', $due->toDateString())
            ->exists();
        if ($already) {
            return false;
        }

        $notifier->toPermission((string) $domain->organization_id, self::SUPPORT_PERMISSION, 'domain.covered_renewal_skipped',
            'Dominio cubierto sin renovar', $domain->name.' vence el '.$due->format('d/m/Y').' pero su servicio está '.$domain->svc_status.': revísalo.', '#dominios');
        $audit->record('domain.covered_renewal_skipped', 'domain', (string) $domain->id, null, null,
            ['real_due' => $due->toDateString(), 'service_status' => $domain->svc_status], $domain->customer_id, ['type' => 'system'], (string) $domain->organization_id);

        return true;
    }
}
