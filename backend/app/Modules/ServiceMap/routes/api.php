<?php

declare(strict_types=1);

use App\Modules\ServiceMap\Http\Controllers\ClientProjectController;
use App\Modules\ServiceMap\Http\Controllers\ComponentDependencyController;
use App\Modules\ServiceMap\Http\Controllers\CustomerServiceMapController;
use App\Modules\ServiceMap\Http\Controllers\Portal\PortalProjectController;
use App\Modules\ServiceMap\Http\Controllers\ProjectComponentController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('customers/{id}/service-map', [CustomerServiceMapController::class, 'show'])
        ->whereUuid('id')->middleware('permission:service_map.client_project.view')->name('customers.service-map');

    // El mapa de servicios es una función vendible (`service_map`): las ESCRITURAS exigen
    // la función en el plan; las LECTURAS quedan abiertas para conservar acceso de solo
    // lectura al retirarla (RN-TEN-022, "lo ya creado queda en solo lectura y exportable").
    Route::prefix('service-map')->name('service-map.')->group(function (): void {
        Route::get('projects', [ClientProjectController::class, 'index'])->middleware('permission:service_map.client_project.view')->name('projects.index');
        Route::post('projects', [ClientProjectController::class, 'store'])->middleware(['feature:service_map', 'permission:service_map.client_project.create', 'idempotency:optional'])->name('projects.store');
        Route::get('projects/{id}', [ClientProjectController::class, 'show'])->whereUuid('id')->middleware('permission:service_map.client_project.view')->name('projects.show');
        Route::patch('projects/{id}', [ClientProjectController::class, 'update'])->whereUuid('id')->middleware(['feature:service_map', 'permission:service_map.client_project.update'])->name('projects.update');
        Route::delete('projects/{id}', [ClientProjectController::class, 'destroy'])->whereUuid('id')->middleware(['feature:service_map', 'permission:service_map.client_project.delete'])->name('projects.destroy');

        Route::get('components', [ProjectComponentController::class, 'index'])->middleware('permission:service_map.project_component.view')->name('components.index');
        Route::post('components', [ProjectComponentController::class, 'store'])->middleware(['feature:service_map', 'permission:service_map.project_component.create', 'idempotency:optional'])->name('components.store');
        Route::get('components/{id}', [ProjectComponentController::class, 'show'])->whereUuid('id')->middleware('permission:service_map.project_component.view')->name('components.show');
        Route::patch('components/{id}', [ProjectComponentController::class, 'update'])->whereUuid('id')->middleware(['feature:service_map', 'permission:service_map.project_component.update'])->name('components.update');
        Route::delete('components/{id}', [ProjectComponentController::class, 'destroy'])->whereUuid('id')->middleware(['feature:service_map', 'permission:service_map.project_component.delete'])->name('components.destroy');
        Route::get('components/{id}/metrics', [ProjectComponentController::class, 'metrics'])->whereUuid('id')->middleware('permission:service_map.component_metric.view')->name('components.metrics');
        Route::post('components/{id}/metrics', [ProjectComponentController::class, 'recordMetric'])->whereUuid('id')->middleware(['feature:service_map', 'permission:service_map.component_metric.create', 'idempotency:optional'])->name('components.metrics.store');

        Route::get('dependencies', [ComponentDependencyController::class, 'index'])->middleware('permission:service_map.component_dependency.view')->name('dependencies.index');
        Route::post('dependencies', [ComponentDependencyController::class, 'store'])->middleware(['feature:service_map', 'permission:service_map.component_dependency.create', 'idempotency:optional'])->name('dependencies.store');
        Route::delete('dependencies/{id}', [ComponentDependencyController::class, 'destroy'])->whereUuid('id')->middleware(['feature:service_map', 'permission:service_map.component_dependency.delete'])->name('dependencies.destroy');
    });
});

// Portal del cliente: solo lo que el operador marcó como visible (solo lectura).
Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::get('projects', [PortalProjectController::class, 'index'])->middleware('permission:portal.service.view')->name('projects.index');
    Route::get('projects/{id}', [PortalProjectController::class, 'show'])->whereUuid('id')->middleware('permission:portal.service.view')->name('projects.show');
});
