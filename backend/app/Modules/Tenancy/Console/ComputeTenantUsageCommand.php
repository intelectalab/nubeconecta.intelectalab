<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Jobs\ComputeTenantUsage;
use App\Shared\Organization\PlanLimits;
use App\Shared\Settings\SettingsReader;
use Illuminate\Console\Command;

/** Consumo diario de los inquilinos frente a su plan (RN-TEN-011). Va aparte del ciclo de vida. */
final class ComputeTenantUsageCommand extends Command
{
    protected $signature = 'tenancy:compute-usage';

    protected $description = 'Mide el consumo diario de cada inquilino contra su plan y avisa al llegar al umbral';

    public function handle(PlanLimits $limits, SettingsReader $settings): int
    {
        $n = (new ComputeTenantUsage)->handle($limits, $settings);
        $this->info("Instantáneas de consumo: {$n}");

        return self::SUCCESS;
    }
}
