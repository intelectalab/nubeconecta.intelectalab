<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Console;

use App\Modules\Dashboard\Jobs\ComputeKpiSnapshots;
use App\Modules\Dashboard\Services\KpiCatalog;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Console\Command;

/** Recalcula en el acto los snapshots de indicadores (la programación vive en routes/console.php). */
final class ComputeKpisCommand extends Command
{
    protected $signature = 'dashboard:compute-kpis
        {--code=* : Solo estos códigos de indicador (KPI-FIN-01)}
        {--organization= : Solo esta organización (uuid)}
        {--date= : Fecha de cálculo YYYY-MM-DD (por defecto hoy)}';

    protected $description = 'Calcula y guarda los valores de los indicadores del panel en kpi_snapshots (ComputeKpiSnapshots)';

    public function handle(CurrentOrganization $org, KpiCatalog $catalog): int
    {
        $job = new ComputeKpiSnapshots(
            force: true,
            codes: $this->option('code') ?: null,
            organizationId: $this->option('organization') ?: null,
            asOf: $this->option('date') ?: null,
        );
        foreach ($job->handle($org, $catalog) as $orgId => $rows) {
            $this->info("Organización {$orgId}: {$rows} snapshots escritos");
        }

        return self::SUCCESS;
    }
}
