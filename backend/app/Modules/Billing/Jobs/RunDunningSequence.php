<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Services\CollectionsService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Cobranza diaria (M-BIL §9 `RunDunningSequence` + `MarkOverdueInvoices`):
 * marca vencidos, registra los avisos de la secuencia y, si está activo
 * `hub.billing.dunning.auto_suspend`, suspende los servicios en mora. Sin
 * recargo por mora (D-04).
 *
 * Recorre TODAS las organizaciones (SaaS multi-inquilino): fija cada una con
 * `runAs` (scope de aplicación + GUC de RLS) para que la mora, los avisos y la
 * suspensión corran por inquilino y no solo para la organización operadora.
 */
final class RunDunningSequence implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{overdue: int, notices: int, suspensions: int} */
    public function handle(CollectionsService $collections, CurrentOrganization $organization): array
    {
        $totals = ['overdue' => 0, 'notices' => 0, 'suspensions' => 0];

        foreach (DB::table('organizations')->whereNull('deleted_at')->pluck('id') as $orgId) {
            $organization->runAs((string) $orgId, function () use ($collections, &$totals): void {
                $totals['overdue'] += $collections->markOverdue();
                $totals['notices'] += $collections->runDunning();
                $totals['suspensions'] += $collections->runSuspensions();
            });
        }

        return $totals;
    }
}
