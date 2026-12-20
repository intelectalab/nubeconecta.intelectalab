<?php

use App\Http\Controllers\Api\V1\AttentionController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DashboardRenewalsController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\KpiController;
use App\Http\Controllers\Api\V1\KpiSeriesController;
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
    // El panel de indicadores es una función del plan (kpi_dashboard, RN-TEN-013): el
    // inquilino sin ella recibe 403 feature_not_in_plan. El resumen del inicio
    // (admin/dashboard*, admin/attention) NO se gatea: es común a todo el personal.
    Route::middleware(['hub.auth', 'user.type:staff', 'feature:kpi_dashboard', 'throttle:60,1'])->get('admin/kpis', KpiController::class)->name('admin.kpis');
    Route::middleware(['hub.auth', 'user.type:staff', 'feature:kpi_dashboard', 'throttle:60,1'])->get('admin/kpis/series', KpiSeriesController::class)->name('admin.kpis.series');
});
