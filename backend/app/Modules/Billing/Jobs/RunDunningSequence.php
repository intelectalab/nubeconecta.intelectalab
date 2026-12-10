<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Services\CollectionsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Cobranza diaria (M-BIL §9 `RunDunningSequence` + `MarkOverdueInvoices`):
 * marca vencidos, registra los avisos de la secuencia y, si está activo
 * `hub.billing.dunning.auto_suspend`, suspende los servicios en mora. Sin
 * recargo por mora (D-04).
 */
final class RunDunningSequence implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{overdue: int, notices: int, suspensions: int} */
    public function handle(CollectionsService $collections): array
    {
        return [
            'overdue' => $collections->markOverdue(),
            'notices' => $collections->runDunning(),
            'suspensions' => $collections->runSuspensions(),
        ];
    }
}
