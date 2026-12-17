<?php

declare(strict_types=1);

namespace App\Modules\Automation;

use App\Modules\Automation\Contracts\RichTextSanitizer;
use App\Modules\Automation\Contracts\RichTextVersions;
use App\Modules\Automation\Services\HtmlRichTextSanitizer;
use App\Modules\Automation\Services\RichTextService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class AutomationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(RichTextSanitizer::class, HtmlRichTextSanitizer::class);
        $this->app->scoped(RichTextVersions::class, RichTextService::class);
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
