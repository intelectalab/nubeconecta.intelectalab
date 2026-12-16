<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console;

use App\Modules\Inventory\Jobs\CheckCapacityThresholds;
use App\Modules\Monitoring\Services\AlertService;
use App\Modules\Work\Services\TaskService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Console\Command;

/** Ejecuta en el acto la revisión de umbrales de capacidad (la programación vive en routes/console.php). */
final class CheckCapacityCommand extends Command
{
    protected $signature = 'hub:inventory:capacity-check';

    protected $description = 'Revisa la saturación de los nodos de hosting y abre/escala/resuelve alertas (CheckCapacityThresholds)';

    public function handle(AlertService $alerts, TaskService $tasks, CurrentOrganization $org): int
    {
        $counts = (new CheckCapacityThresholds)->handle($org, $alerts, $tasks);
        $this->info("Alertas de capacidad: abiertas {$counts['raised']}, escaladas {$counts['escalated']}, resueltas {$counts['resolved']}");

        return self::SUCCESS;
    }
}
