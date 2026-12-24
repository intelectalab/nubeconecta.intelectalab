<?php

declare(strict_types=1);

use App\Modules\Services\Http\Controllers\Portal\PortalServiceAccessController;
use App\Modules\Services\Http\Controllers\Portal\PortalServiceController;
use App\Modules\Services\Http\Controllers\Portal\PortalServiceCpanelController;
use App\Modules\Services\Http\Controllers\ServiceController;
use App\Modules\Services\Http\Controllers\Portal\PortalServiceOptionsController;
use App\Modules\Services\Http\Controllers\ServiceRequestController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo Services (M-SRV, franja MVP) bajo /api/v1. Las transiciones
| exigen Idempotency-Key; suspender, reactivar y cancelar exigen motivo.
*/

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('services', [ServiceController::class, 'index'])->middleware('permission:services.service.view')->name('services.index');
    Route::get('services/summary', [ServiceController::class, 'summary'])->middleware('permission:services.service.view')->name('services.summary');
    Route::get('services/{id}', [ServiceController::class, 'show'])->whereUuid('id')->middleware('permission:services.service.view')->name('services.show');
    Route::post('services/{id}/activate', [ServiceController::class, 'activate'])->whereUuid('id')->middleware(['permission:services.service.update', 'idempotency'])->name('services.activate');
    Route::post('services/{id}/suspend', [ServiceController::class, 'suspend'])->whereUuid('id')->middleware(['permission:services.service.suspend', 'idempotency'])->name('services.suspend');
    Route::post('services/{id}/reactivate', [ServiceController::class, 'reactivate'])->whereUuid('id')->middleware(['permission:services.service.suspend', 'idempotency'])->name('services.reactivate');
    Route::post('services/{id}/cancel', [ServiceController::class, 'cancel'])->whereUuid('id')->middleware(['permission:services.service.delete', 'idempotency'])->name('services.cancel');
    Route::patch('services/{id}/access', [ServiceController::class, 'setAccess'])->whereUuid('id')->middleware('permission:services.service.update')->name('services.access');
    // Solicitudes de los clientes: la cancelación la confirma quien puede cancelar servicios; el cambio de plan que no salió
    // solo lo resuelve quien opera los proveedores (Soporte), con el mismo permiso que los registros de dominio.
    Route::get('service-requests', [ServiceRequestController::class, 'index'])->middleware('permission:services.service.view')->name('service-requests.index');
    Route::post('service-requests/{id}/approve', [ServiceRequestController::class, 'approve'])->whereUuid('id')->middleware(['permission:services.service.delete', 'idempotency'])->name('service-requests.approve');
    Route::post('service-requests/{id}/reject', [ServiceRequestController::class, 'reject'])->whereUuid('id')->middleware(['permission:services.service.delete', 'idempotency'])->name('service-requests.reject');
    Route::post('service-requests/{id}/retry', [ServiceRequestController::class, 'retry'])->whereUuid('id')->middleware(['permission:orders.provisioning_run.create', 'idempotency'])->name('service-requests.retry');
    Route::post('service-requests/{id}/complete', [ServiceRequestController::class, 'complete'])->whereUuid('id')->middleware(['permission:orders.provisioning_run.create', 'idempotency'])->name('service-requests.complete');
});

Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::get('services', [PortalServiceController::class, 'index'])->middleware('permission:portal.service.view')->name('services.index');
    Route::get('services/{id}', [PortalServiceController::class, 'show'])->whereUuid('id')->middleware('permission:portal.service.view')->name('services.show');
    Route::post('services/{id}/access/reveal', [PortalServiceAccessController::class, 'reveal'])->whereUuid('id')->middleware(['permission:portal.service.view', 'throttle:identity-mfa'])->name('services.access.reveal');
    // P1: entrar a cPanel es una acción, no una lectura; exige su propio permiso (el OpenAPI ya lo declara así).
    Route::post('services/{id}/cpanel-session', [PortalServiceCpanelController::class, 'open'])->whereUuid('id')->middleware(['permission:portal.cpanel_session.create', 'throttle:identity-mfa'])->name('services.cpanel.open');
    // Autoservicio: renovar lo paga quien puede comprar; cambiar de plan o cancelar, solo el cliente administrador.
    Route::get('services/{id}/options', [PortalServiceOptionsController::class, 'show'])->whereUuid('id')->middleware('permission:portal.service.view')->name('services.options');
    Route::post('services/{id}/renewal', [PortalServiceOptionsController::class, 'renew'])->whereUuid('id')->middleware(['permission:portal.order.create', 'throttle:card-start', 'idempotency'])->name('services.renewal');
    Route::post('services/{id}/plan-change', [PortalServiceOptionsController::class, 'changePlan'])->whereUuid('id')->middleware(['permission:portal.service_request.create', 'throttle:card-start', 'idempotency'])->name('services.plan-change');
    Route::post('services/{id}/cancellation', [PortalServiceOptionsController::class, 'cancel'])->whereUuid('id')->middleware(['permission:portal.service_request.create', 'idempotency'])->name('services.cancellation');
    Route::post('services/{id}/requests/{item}/withdraw', [PortalServiceOptionsController::class, 'withdraw'])->whereUuid(['id', 'item'])->middleware(['permission:portal.service_request.create', 'idempotency'])->name('services.requests.withdraw');
});
