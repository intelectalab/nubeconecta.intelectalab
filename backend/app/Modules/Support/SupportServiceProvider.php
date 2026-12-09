<?php

declare(strict_types=1);

namespace App\Modules\Support;

use App\Modules\Support\Console\CheckSlaCommand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class SupportServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
        if ($this->app->runningInConsole()) {
            $this->commands([CheckSlaCommand::class]);
        }
    }
}
