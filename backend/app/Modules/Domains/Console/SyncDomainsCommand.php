<?php

declare(strict_types=1);

namespace App\Modules\Domains\Console;

use App\Modules\Domains\Jobs\SyncDomains;
use Illuminate\Console\Command;

/** Ejecuta en el acto la sincronización de dominios (la programación vive en routes/console.php). */
final class SyncDomainsCommand extends Command
{
    protected $signature = 'hub:domains:sync';

    protected $description = 'Refresca vencimientos, bloqueos y nameservers desde el registrador, solo lectura (SyncDomains)';

    public function handle(): int
    {
        $r = app()->call([new SyncDomains, 'handle']);
        $this->info("Cuentas: {$r['accounts']}; dominios: {$r['domains']}; actualizados: {$r['updated']}; fallidos: {$r['failed']}");

        return self::SUCCESS;
    }
}
