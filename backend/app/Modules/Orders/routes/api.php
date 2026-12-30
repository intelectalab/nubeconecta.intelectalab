<?php

declare(strict_types=1);

use App\Modules\Orders\Http\Controllers\OrderController;
use App\Modules\Orders\Http\Controllers\Portal\PortalCheckoutSessionController;
use App\Modules\Orders\Http\Controllers\PublicCartController;
use App\Modules\Orders\Http\Controllers\PublicCheckoutSessionController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo Orders (M-ORD, franja MVP), cargadas por OrdersServiceProvider
| bajo /api/v1 con el grupo `api` (nombres api.v1.*). Crear, aprobar y anular
| exigen Idempotency-Key (M-ORD §5).
*/

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('orders', [OrderController::class, 'index'])->middleware('permission:orders.order.view')->name('orders.index');
    Route::get('orders/summary', [OrderController::class, 'summary'])->middleware('permission:orders.order.view')->name('orders.summary');
    Route::post('orders', [OrderController::class, 'store'])->middleware(['permission:orders.order.create', 'idempotency'])->name('orders.store');
    Route::post('orders/totals-preview', [OrderController::class, 'preview'])->middleware('permission:orders.order.create')->name('orders.totals-preview');
    Route::get('orders/{id}', [OrderController::class, 'show'])->whereUuid('id')->middleware('permission:orders.order.view')->name('orders.show');
    Route::patch('orders/{id}', [OrderController::class, 'update'])->whereUuid('id')->middleware('permission:orders.order.update')->name('orders.update');
    Route::post('orders/{id}/approve', [OrderController::class, 'approve'])->whereUuid('id')->middleware(['permission:orders.order.approve', 'idempotency'])->name('orders.approve');
    Route::post('orders/{id}/cancel', [OrderController::class, 'cancel'])->whereUuid('id')->middleware(['permission:orders.order.update', 'idempotency'])->name('orders.cancel');
});

/*
| Carrito de la compra en línea (M-ORD, historias 346/347). API PÚBLICA sin sesión: el
| token del carrito (en la ruta) es la credencial; la organización y la marca salen del
| contexto (host del inquilino, ResolveTenantFromHost). El precio lo fija SIEMPRE el
| servidor. Tramo 1: planes (hosting). El dominio dentro del carrito llega en el Tramo 2.
*/
Route::prefix('public/carts')->name('public.carts.')->middleware('throttle:public-carts')->group(function (): void {
    Route::post('/', [PublicCartController::class, 'store'])->name('store');
    Route::get('{token}', [PublicCartController::class, 'show'])->where('token', '[A-Za-z0-9]{20,64}')->name('show');
    Route::post('{token}/items', [PublicCartController::class, 'addItem'])->where('token', '[A-Za-z0-9]{20,64}')->name('items.store');
    Route::patch('{token}/items/{itemId}', [PublicCartController::class, 'updateItem'])->where('token', '[A-Za-z0-9]{20,64}')->whereUuid('itemId')->name('items.update');
    Route::delete('{token}/items/{itemId}', [PublicCartController::class, 'removeItem'])->where('token', '[A-Za-z0-9]{20,64}')->whereUuid('itemId')->name('items.destroy');
    Route::post('{token}/coupon', [PublicCartController::class, 'applyCoupon'])->where('token', '[A-Za-z0-9]{20,64}')->name('coupon.store');
    Route::delete('{token}/coupon', [PublicCartController::class, 'removeCoupon'])->where('token', '[A-Za-z0-9]{20,64}')->name('coupon.destroy');
});

/*
| Compra en línea del comprador INVITADO (M-ORD, Tramo 3, prototipo del carrito). API PÚBLICA sin
| sesión: la organización sale del host y el token del carrito es la credencial. Confirma el carrito
| (crea la ficha de cliente desde los datos), verifica el correo con un código antes de pagar, y
| cobra con tarjeta. El acceso al portal y las credenciales nacen AL PAGAR (listener de autoservicio).
*/
Route::prefix('public/checkout-sessions')->name('public.checkout-sessions.')->middleware('throttle:public-carts')->group(function (): void {
    Route::post('/', [PublicCheckoutSessionController::class, 'store'])->middleware('idempotency:optional')->name('store');
    Route::get('{id}', [PublicCheckoutSessionController::class, 'show'])->whereUuid('id')->name('show');
    Route::post('{id}/verify-email', [PublicCheckoutSessionController::class, 'verifyEmail'])->whereUuid('id')->name('verify-email');
    Route::post('{id}/resend-verification', [PublicCheckoutSessionController::class, 'resendVerification'])->whereUuid('id')->name('resend-verification');
    Route::post('{id}/cancel', [PublicCheckoutSessionController::class, 'cancel'])->whereUuid('id')->name('cancel');
    Route::post('{id}/pay', [PublicCheckoutSessionController::class, 'pay'])->whereUuid('id')->middleware('idempotency:optional')->name('pay');
});

/*
| Compra en línea desde el portal del cliente (M-ORD, Tramos 3a y 3b). Confirma el carrito en una
| checkout_session (3a) y la cobra con tarjeta (3b, /pay). El cumplimiento ocurre al confirmarse
| el pago (webhook), reusando el flujo de autoservicio. Cliente con sesión.
*/
Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::post('checkout-sessions', [PortalCheckoutSessionController::class, 'store'])->middleware(['permission:portal.order.create', 'idempotency:optional'])->name('checkout-sessions.store');
    Route::get('checkout-sessions/{id}', [PortalCheckoutSessionController::class, 'show'])->whereUuid('id')->middleware('permission:portal.order.view')->name('checkout-sessions.show');
    Route::post('checkout-sessions/{id}/cancel', [PortalCheckoutSessionController::class, 'cancel'])->whereUuid('id')->middleware('permission:portal.order.create')->name('checkout-sessions.cancel');
    Route::post('checkout-sessions/{id}/pay', [PortalCheckoutSessionController::class, 'pay'])->whereUuid('id')->middleware(['permission:portal.order.create', 'idempotency:optional'])->name('checkout-sessions.pay');
});
