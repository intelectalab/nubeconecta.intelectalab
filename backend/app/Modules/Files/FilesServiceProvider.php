<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Files\Contracts\FileScanner;
use App\Modules\Files\Contracts\ImageStore;
use App\Modules\Files\Contracts\PublicImageStore;
use App\Modules\Files\Services\ClamAvFileScanner;
use App\Modules\Files\Services\FileService;
use App\Modules\Files\Services\ImageStoreService;
use App\Modules\Files\Services\PublicImageStoreService;
use App\Modules\Files\Services\NullFileScanner;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class FilesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(FileService::class);
        $this->app->scoped(ImageStore::class, ImageStoreService::class);
        $this->app->scoped(PublicImageStore::class, PublicImageStoreService::class);
        $this->app->bind(FileScanner::class, function (): FileScanner {
            $cfg = (array) config('hub.files.scan', []);
            if (! ($cfg['enabled'] ?? false) || ($cfg['driver'] ?? 'clamav') !== 'clamav') {
                return new NullFileScanner;
            }

            return new ClamAvFileScanner(
                (string) ($cfg['host'] ?? 'clamav'),
                (int) ($cfg['port'] ?? 3310),
                (int) ($cfg['timeout'] ?? 30),
            );
        });
    }

    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
