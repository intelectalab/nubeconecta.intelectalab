<?php

declare(strict_types=1);

namespace App\Modules\Work;

use App\Modules\Work\Contracts\ProjectMilestonePlanner;
use App\Modules\Work\Services\MilestoneLifecycle;
use App\Modules\Work\Services\MilestonePlanner;
use App\Modules\Work\Services\TaskService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class WorkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TaskService::class);
        $this->app->scoped(MilestoneLifecycle::class);
        $this->app->scoped(ProjectMilestonePlanner::class, MilestonePlanner::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
