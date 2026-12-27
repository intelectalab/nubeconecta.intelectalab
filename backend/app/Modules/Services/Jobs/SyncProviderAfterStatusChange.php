<?php

declare(strict_types=1);

namespace App\Modules\Services\Jobs;

use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Models\Service;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Lleva al proveedor el cambio de estado de un servicio (RN-SRV-005). El estado comercial ya cambió
 * en NubeConecta; este trabajo suspende o reactiva la cuenta de cPanel en el WHM de la organización.
 * Si no hay conector, el recurso no es de hosting o el proveedor rechaza la orden, crea una tarea
 * para el personal con el procedimiento: el cambio nunca queda solo en la pantalla.
 *
 * Al CANCELAR no se borra nada: la cuenta se suspende y se crea una tarea de baja, porque la
 * eliminación exige respaldo y aprobación (RN-SRV-008).
 */
final class SyncProviderAfterStatusChange implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const EXPECTED = ['suspend' => 'suspended', 'reactivate' => 'active', 'cancel' => 'cancelled'];

    public int $tries = 1;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $serviceId,
        public readonly string $action,
    ) {}

    public function handle(CurrentOrganization $organization, OrgConnectorGateways $gateways, TaskService $tasks, AuditLogger $audit): void
    {
        $organization->set($this->organizationId);
        $service = Service::query()->find($this->serviceId);
        // Si el servicio volvió a cambiar mientras el trabajo esperaba en cola, manda el cambio más reciente.
        if ($service === null || $service->status !== (self::EXPECTED[$this->action] ?? null)) {
            return;
        }

        $accounts = HostingAccount::query()->where('service_id', $service->id)->whereIn('status', ['active', 'suspended'])->get();
        if ($accounts->isEmpty()) {
            // Nunca llegó a activarse: no hay nada que tocar en ningún proveedor.
            if ($service->activated_at !== null) {
                $this->manualTask($tasks, $service, null, null);
            }

            return;
        }

        $whm = $gateways->whmForOrg($this->organizationId);
        foreach ($accounts as $account) {
            if ($whm === null) {
                $this->manualTask($tasks, $service, $account, 'La organización no tiene una cuenta WHM conectada.');

                continue;
            }
            $target = $this->action === 'reactivate' ? 'active' : 'suspended';
            try {
                $result = $this->action === 'reactivate' ? $whm->unsuspendAccount($account->username) : $whm->suspendAccount($account->username);
            } catch (Throwable $e) {
                Log::error('services.provider_sync_failed', ['service_id' => $service->id, 'action' => $this->action, 'exception' => $e::class]);
                $result = ['ok' => false, 'error' => 'error inesperado; revise el registro del sistema'];
            }
            if (! ($result['ok'] ?? false)) {
                $this->manualTask($tasks, $service, $account, 'WHM rechazó la orden: '.($result['error'] ?? 'error desconocido').'.');

                continue;
            }
            $before = ['status' => $account->status];
            $account->forceFill(['status' => $target])->save();
            $audit->record('hosting_account.'.($target === 'active' ? 'unsuspended' : 'suspended'), 'hosting_account', $account->id, $before, ['status' => $target],
                ['service_id' => $service->id, 'connector' => 'whm'], $service->customer_id, ['type' => 'system', 'id' => null]);
            if ($this->action === 'cancel') {
                $this->manualTask($tasks, $service, $account, 'La cuenta ya quedó suspendida en WHM.');
            }
        }
    }

    private function manualTask(TaskService $tasks, Service $service, ?HostingAccount $account, ?string $detail): void
    {
        $key = "provider_sync:{$service->id}:{$this->action}:".($account?->id ?? 'none');
        $open = DB::table('tasks')->where('organization_id', $this->organizationId)->where('service_id', $service->id)
            ->whereRaw("custom->>'provider_sync' = ?", [$key])->whereNotIn('status', ['done', 'cancelled'])->whereNull('deleted_at')->exists();
        if ($open) {
            return;
        }
        $what = $account !== null ? "la cuenta {$account->username} ({$account->primary_domain})" : 'el recurso del servicio';
        [$title, $steps] = match ($this->action) {
            'suspend' => ["Suspender en el proveedor: {$service->code}", "Suspenda {$what} en el panel del proveedor y marque esta tarea como hecha."],
            'reactivate' => ["Reactivar en el proveedor: {$service->code}", "Reactive {$what} en el panel del proveedor y compruebe que responde."],
            default => ["Dar de baja en el proveedor: {$service->code}", "1) Haga un respaldo de {$what}. 2) Confirme la baja con el responsable. 3) Elimine el recurso en el proveedor."],
        };
        $tasks->create([
            'title' => $title,
            'description' => trim(($detail ?? 'Este servicio no tiene un conector automático.').' '.$steps),
            'priority' => $this->action === 'cancel' ? 'medium' : 'high',
            'customer_id' => $service->customer_id, 'service_id' => $service->id,
            'requires_approval' => $this->action === 'cancel',
            'custom' => ['provider_sync' => $key],
        ]);
    }
}
