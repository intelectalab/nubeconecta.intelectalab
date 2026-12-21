<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Contracts\ProjectMilestonePlanner;
use App\Modules\Work\Models\WorkMilestone;
use App\Modules\Work\Models\WorkProject;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Crea el proyecto de trabajo y sus hitos desde las fases de una propuesta aceptada (RN-SAL-014). */
final class MilestonePlanner implements ProjectMilestonePlanner
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function projectIdForQuote(string $quoteId): ?string
    {
        $id = WorkProject::query()->where('quote_id', $quoteId)->value('id');

        return $id === null ? null : (string) $id;
    }

    public function planFromQuote(array $plan): array
    {
        return DB::transaction(function () use ($plan): array {
            // El índice único work_projects_quote_uq garantiza un solo proyecto por propuesta.
            $existing = WorkProject::query()->where('quote_id', $plan['quote_id'])->lockForUpdate()->first();
            if ($existing !== null) {
                return ['work_project_id' => $existing->id, 'created' => false, 'milestone_count' => $existing->milestones()->count()];
            }

            $phases = $plan['phases'];
            usort($phases, fn (array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']);
            $hours = array_sum(array_map(fn (array $p): float => (float) ($p['hours'] ?? 0), $phases));

            $project = new WorkProject;
            $project->forceFill([
                'code' => $plan['code'], 'name' => $plan['name'], 'customer_id' => $plan['customer_id'], 'owner_id' => $plan['owner_id'],
                'quote_id' => $plan['quote_id'], 'status' => 'active', 'hours_budget' => $hours > 0 ? $hours : null,
                'support_days_per_phase' => $plan['support_days_per_phase'] ?? null, 'golive_support_months' => $plan['golive_support_months'] ?? null,
            ])->save();

            $firstAlways = null;
            foreach ($phases as $i => $phase) {
                if ($phase['activation'] === 'always') { $firstAlways = $i; break; }
            }
            foreach ($phases as $i => $phase) {
                $active = $i === $firstAlways;
                (new WorkMilestone)->forceFill([
                    'work_project_id' => $project->id, 'quote_phase_id' => $phase['quote_phase_id'], 'name' => $phase['name'],
                    'sort_order' => $phase['sort_order'], 'activation' => $phase['activation'],
                    'status' => $active ? 'active' : 'pending', 'activated_at' => $active ? now() : null,
                    'hours_budget' => $phase['hours'], 'amount_minor' => $phase['amount_minor'], 'currency' => $phase['currency'],
                ])->save();
            }

            $this->audit->record('work_project.created_from_quote', 'work_project', $project->id, null, $project->attributesToArray(),
                ['quote_id' => $plan['quote_id'], 'milestones' => count($phases)], $plan['customer_id']);

            return ['work_project_id' => $project->id, 'created' => true, 'milestone_count' => count($phases)];
        });
    }
}
