<?php

declare(strict_types=1);

use App\Modules\Saas\Http\Controllers\SaasInstanceController;
use App\Modules\Saas\Http\Controllers\SaasPlatformController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo Saas (SAA), fase 1: CRUD manual de plataformas e instancias. Sincronización,
| exportación y aprovisionamiento quedan fuera hasta la fase 2 (no se registran rutas decorativas).
*/

Route::prefix('admin')->name('admin.saas.')->middleware(['hub.auth', 'user.type:staff', 'throttle:120,1'])->group(function (): void {
    Route::get('saas-platforms', [SaasPlatformController::class, 'index'])->middleware('permission:saas.saas_platform.view')->name('platforms.index');
    Route::post('saas-platforms', [SaasPlatformController::class, 'store'])->middleware(['permission:saas.saas_platform.create', 'idempotency:optional'])->name('platforms.store');
    Route::get('saas-platforms/{id}', [SaasPlatformController::class, 'show'])->whereUuid('id')->middleware('permission:saas.saas_platform.view')->name('platforms.show');
    Route::patch('saas-platforms/{id}', [SaasPlatformController::class, 'update'])->whereUuid('id')->middleware('permission:saas.saas_platform.update')->name('platforms.update');
    Route::delete('saas-platforms/{id}', [SaasPlatformController::class, 'destroy'])->whereUuid('id')->middleware('permission:saas.saas_platform.delete')->name('platforms.destroy');

    Route::get('saas-instances', [SaasInstanceController::class, 'index'])->middleware('permission:saas.saas_instance.view')->name('instances.index');
    Route::get('saas-instances/over-limit', [SaasInstanceController::class, 'overLimit'])->middleware('permission:saas.saas_instance.view')->name('instances.over-limit');
    Route::post('saas-instances', [SaasInstanceController::class, 'store'])->middleware(['permission:saas.saas_instance.create', 'idempotency:optional'])->name('instances.store');
    Route::get('saas-instances/{id}', [SaasInstanceController::class, 'show'])->whereUuid('id')->middleware('permission:saas.saas_instance.view')->name('instances.show');
    Route::patch('saas-instances/{id}', [SaasInstanceController::class, 'update'])->whereUuid('id')->middleware('permission:saas.saas_instance.update')->name('instances.update');
    Route::delete('saas-instances/{id}', [SaasInstanceController::class, 'destroy'])->whereUuid('id')->middleware('permission:saas.saas_instance.delete')->name('instances.destroy');
});
