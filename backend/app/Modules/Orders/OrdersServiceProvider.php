<?php

declare(strict_types=1);

namespace App\Modules\Orders;

use App\Modules\Orders\Services\CartService;
use App\Modules\Orders\Services\CheckoutSessionService;
use App\Modules\Orders\Services\OrderService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Orders (M-ORD, franja MVP): pedidos de venta con líneas de planes del
 * catálogo, totales con IGV, aprobar y anular. Evento público: OrderApproved.
 */
final class OrdersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(OrderService::class);
        $this->app->scoped(CartService::class);
        $this->app->scoped(CheckoutSessionService::class);
    }

    public function boot(): void
    {
        // Límite por IP del visitante para la API pública del carrito (sin sesión).
        RateLimiter::for('public-carts', fn (Request $request) => Limit::perMinute(60)->by('public-carts:'.$request->ip()));

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
