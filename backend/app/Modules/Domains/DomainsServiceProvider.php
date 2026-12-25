<?php

declare(strict_types=1);

namespace App\Modules\Domains;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Console\SyncDomainsCommand;
use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Domains\Services\DomainService;
use App\Modules\Domains\Services\Whois\RegistryLookup;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class DomainsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(DomainService::class);
        $this->app->singleton(RegistrarConnectorFactory::class);
        // Motor WHOIS propio (RDAP y WHOIS de cada registro).
        $this->app->bind(DomainLookup::class, RegistryLookup::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncDomainsCommand::class]);
        }
        if (! $this->app->routesAreCached()) { Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php'); }
    }
}
