<?php

declare(strict_types=1);

namespace App\Modules\Providers;

use App\Modules\Providers\Console\ConnectIntegrationCommand;
use App\Modules\Providers\Contracts\OrgConnectorCredentials;
use App\Modules\Providers\Services\OrgConnectorCredentialsResolver;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ProvidersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Credenciales por organización desde la Bóveda (aprovisionamiento por-org, W1).
        $this->app->bind(OrgConnectorCredentials::class, OrgConnectorCredentialsResolver::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ConnectIntegrationCommand::class]);
        }
    }
}
