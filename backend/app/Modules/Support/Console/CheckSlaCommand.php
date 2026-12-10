<?php

declare(strict_types=1);

namespace App\Modules\Support\Console;

use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Support\Jobs\CheckSlaBreaches;
use App\Modules\Support\Services\SlaService;
use Illuminate\Console\Command;

/** Ejecuta en el acto la evaluación de SLA (la programación vive en routes/console.php). */
final class CheckSlaCommand extends Command
{
    protected $signature = 'hub:support:check-sla';

    protected $description = 'Marca incumplimientos de SLA y notifica las alertas del día (CheckSlaBreaches)';

    public function handle(SlaService $sla, UserNotifier $notifier): int
    {
        $result = (new CheckSlaBreaches)->handle($sla, $notifier);
        $this->info("Evaluados: {$result['evaluated']}; incumplidos nuevos: {$result['breached']}; alertas: {$result['alerts']}");

        return self::SUCCESS;
    }
}
