<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Jobs;

use App\Modules\Inventory\Models\HostingNode;
use App\Modules\Monitoring\Models\Alert;
use App\Modules\Monitoring\Services\AlertService;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * CheckCapacityThresholds (M-INV, historia 41): revisa los nodos de hosting activos de
 * cada organización y, según sus umbrales (override del nodo o inventory.capacity_thresholds),
 * abre una alerta de capacidad por nodo (dedup por dedupe_key → idempotente), la escala si sube
 * de banda, opcionalmente crea una tarea para operaciones, y la resuelve sola al recuperarse.
 */
final class CheckCapacityThresholds implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{raised: int, escalated: int, resolved: int} */
    public function handle(CurrentOrganization $org, AlertService $alerts, TaskService $tasks): array
    {
        $counts = ['raised' => 0, 'escalated' => 0, 'resolved' => 0];

        foreach (DB::table('organizations')->whereNull('deleted_at')->pluck('id') as $orgId) {
            $org->set((string) $orgId);
            $settings = new SettingsReader($org); // instancia fresca: el memo no cruza organizaciones
            $global = (array) $settings->get('inventory.capacity_thresholds', [70, 85, 95]);
            $createTask = (bool) $settings->get('inventory.capacity_alert_creates_task', true);

            HostingNode::query()->where('status', 'active')->orderBy('id')
                ->chunkById(100, function (Collection $nodes) use ($global, $createTask, $alerts, $tasks, &$counts): void {
                    foreach ($nodes as $node) {
                        $this->evaluate($node, $global, $createTask, $alerts, $tasks, $counts);
                    }
                });
        }

        return $counts;
    }

    /**
     * @param  list<int|string>  $global
     * @param  array{raised: int, escalated: int, resolved: int}  $counts
     */
    private function evaluate(HostingNode $node, array $global, bool $createTask, AlertService $alerts, TaskService $tasks, array &$counts): void
    {
        $snap = $node->capacitySnapshot($global);
        $dedupe = "capacity:node:{$node->id}";

        if ($snap['threshold_level'] === null) {
            if (Alert::query()->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->exists()) {
                $alerts->autoResolve($dedupe);
                $counts['resolved']++;
            }

            return;
        }

        $severity = $this->severity($snap);
        $detail = [
            'hostname' => $node->hostname, 'usage_percent' => $snap['usage_percent'], 'disk_percent' => $snap['disk_percent'],
            'accounts_percent' => $snap['accounts_percent'], 'threshold_level' => $snap['threshold_level'], 'thresholds' => $snap['thresholds'],
        ];
        $existing = Alert::query()->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->first();

        $alert = $alerts->raise([
            'type' => 'capacity', 'severity' => $severity, 'title' => "Nodo {$node->hostname} al {$snap['usage_percent']}% de capacidad",
            'dedupe_key' => $dedupe, 'source_type' => 'hosting_node', 'source_id' => (string) $node->id, 'detail' => $detail,
        ]);

        if ($existing === null) {
            $counts['raised']++;
            if ($createTask) {
                $this->createTask($node, $alert, $tasks, $severity);
            }

            return;
        }

        $before = $alert->severity;
        $alerts->escalate($alert, $severity, $detail);
        if ($alert->refresh()->severity !== $before) {
            $counts['escalated']++;
        }
    }

    private function createTask(HostingNode $node, Alert $alert, TaskService $tasks, string $severity): void
    {
        $task = $tasks->create([
            'title' => "Liberar capacidad en {$node->hostname}",
            'description' => "El nodo {$node->hostname} superó un umbral de saturación. Revise cuentas, amplíe disco o migre clientes.",
            'priority' => $severity,
        ]);
        // create() fija source_type=manual; para esta tarea de alerta se marca su origen y se enlaza en la alerta.
        DB::table('tasks')->where('id', $task->id)->update(['source_type' => 'alert', 'source_id' => $alert->id]);
        DB::table('alerts')->where('id', $alert->id)->update(['task_id' => $task->id]);
    }

    /**
     * @param  array{over_critical: bool, threshold_level: int|null, thresholds: list<int>}  $snap
     */
    private function severity(array $snap): string
    {
        if ($snap['over_critical']) {
            return 'critical';
        }
        if (count($snap['thresholds']) > 1 && $snap['threshold_level'] === $snap['thresholds'][0]) {
            return 'medium';
        }

        return 'high';
    }
}
