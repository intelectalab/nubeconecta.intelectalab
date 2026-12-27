<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Jobs\RunDunningSequence;
use Illuminate\Console\Command;

/** Ejecuta en el acto la cobranza diaria (la programación vive en routes/console.php). */
final class RunDunningCommand extends Command
{
    protected $signature = 'hub:billing:dunning';

    protected $description = 'Marca comprobantes vencidos y registra los avisos de cobranza del día (RunDunningSequence)';

    public function handle(): int
    {
        /** @var array{overdue: int, notices: int, suspensions: int} $result */
        $result = app()->call([new RunDunningSequence, 'handle']);
        $this->info("Vencidos: {$result['overdue']}; avisos registrados: {$result['notices']}; servicios suspendidos: {$result['suspensions']}");

        return self::SUCCESS;
    }
}
