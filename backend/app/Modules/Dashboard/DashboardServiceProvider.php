<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Dashboard\Console\ComputeKpisCommand;
use Illuminate\Support\ServiceProvider;

/** DSH no es un módulo con rutas de negocio: solo escribe sus tablas kpi_* mediante el job de cálculo. */
final class DashboardServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ComputeKpisCommand::class]);
        }
    }
}
