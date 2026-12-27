<?php

use App\Http\Controllers\Api\V1\AttentionController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DashboardRenewalsController;
use App\Http\Controllers\Api\V1\GlobalSearchController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\KpiController;
use App\Http\Controllers\Api\V1\KpiSeriesController;
use App\Http\Controllers\Api\V1\WorkQueueController;
use App\Modules\Dashboard\Http\Controllers\KpiTargetController;
use Illuminate\Support\Facades\Route;

/*
| Rutas de la API (prefijo /api, registrado en bootstrap/app.php).
| Contrato: docs/06-api.md, bajo /api/v1/{admin,portal,public/wp,webhooks,auth}.
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('health', HealthController::class)->middleware('throttle:60,1')->name('health');
    // throttle: tope de seguridad por usuario (el endpoint hace 4 agregados pesados);
    // 60/min sobra para el uso real (una carga por vista) y frena bucles accidentales.
    Route::middleware(['hub.auth', 'user.type:staff', 'throttle:60,1'])->get('admin/dashboard', DashboardController::class)->name('admin.dashboard');
    Route::middleware(['hub.auth', 'user.type:staff', 'throttle:60,1'])->get('admin/dashboard/renewals', DashboardRenewalsController::class)->name('admin.dashboard.renewals');
    Route::middleware(['hub.auth', 'user.type:staff', 'throttle:60,1'])->get('admin/attention', AttentionController::class)->name('admin.attention');
    // Búsqueda global sobre datos reales; cada tipo se filtra por su propio permiso.
    Route::middleware(['hub.auth', 'user.type:staff', 'throttle:120,1,admin-search'])->get('admin/search', GlobalSearchController::class)->name('admin.search');
    // «Pendiente hoy» del escritorio de cada persona.
    Route::middleware(['hub.auth', 'user.type:staff', 'throttle:60,1,work-queue'])->get('auth/me/work-queue', WorkQueueController::class)->name('auth.me.work-queue');
    // El panel de indicadores es una función del plan (kpi_dashboard, RN-TEN-013): el
    // inquilino sin ella recibe 403 feature_not_in_plan. El resumen del inicio
    // (admin/dashboard*, admin/attention) NO se gatea: es común a todo el personal.
    Route::middleware(['hub.auth', 'user.type:staff', 'feature:kpi_dashboard', 'throttle:60,1'])->get('admin/kpis', KpiController::class)->name('admin.kpis');
    Route::middleware(['hub.auth', 'user.type:staff', 'feature:kpi_dashboard', 'throttle:60,1'])->get('admin/kpis/series', KpiSeriesController::class)->name('admin.kpis.series');
    // Metas de los indicadores (docs/14, dashboard.kpi_target.*).
    Route::middleware(['hub.auth', 'user.type:staff', 'feature:kpi_dashboard', 'throttle:120,1'])->prefix('admin/kpi-targets')->name('admin.kpi-targets.')->group(function (): void {
        Route::get('/', [KpiTargetController::class, 'index'])->middleware('permission:dashboard.kpi_target.view')->name('index');
        Route::post('/', [KpiTargetController::class, 'store'])->middleware('permission:dashboard.kpi_target.create')->name('store');
        Route::patch('{id}', [KpiTargetController::class, 'update'])->whereUuid('id')->middleware('permission:dashboard.kpi_target.update')->name('update');
        Route::delete('{id}', [KpiTargetController::class, 'destroy'])->whereUuid('id')->middleware('permission:dashboard.kpi_target.delete')->name('destroy');
    });
});
