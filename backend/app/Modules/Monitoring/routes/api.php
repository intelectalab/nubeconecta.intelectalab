<?php

declare(strict_types=1);

use App\Modules\Monitoring\Http\Controllers\AlertController;
use App\Modules\Monitoring\Http\Controllers\BackupPolicyController;
use App\Modules\Monitoring\Http\Controllers\BackupRunController;
use App\Modules\Monitoring\Http\Controllers\BackupToolAccountController;
use App\Modules\Monitoring\Http\Controllers\IncidentController;
use App\Modules\Monitoring\Http\Controllers\MonitorController;
use App\Modules\Monitoring\Http\Controllers\Portal\PortalBackupController;
use App\Modules\Monitoring\Http\Controllers\Portal\PortalRestoreRequestController;
use App\Modules\Monitoring\Http\Controllers\Portal\PortalStatusController;
use App\Modules\Monitoring\Http\Controllers\RestoreRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('monitors', [MonitorController::class, 'index'])->middleware('permission:monitoring.monitor.view')->name('monitors.index');
    Route::post('monitors', [MonitorController::class, 'store'])->middleware('permission:monitoring.monitor.create')->name('monitors.store');
    Route::get('monitors/{id}', [MonitorController::class, 'show'])->whereUuid('id')->middleware('permission:monitoring.monitor.view')->name('monitors.show');
    Route::patch('monitors/{id}', [MonitorController::class, 'update'])->whereUuid('id')->middleware('permission:monitoring.monitor.update')->name('monitors.update');
    Route::post('monitors/{id}/activate', [MonitorController::class, 'activate'])->whereUuid('id')->middleware('permission:monitoring.monitor.update')->name('monitors.activate');
    Route::post('monitors/{id}/pause', [MonitorController::class, 'pause'])->whereUuid('id')->middleware('permission:monitoring.monitor.update')->name('monitors.pause');
    Route::delete('monitors/{id}', [MonitorController::class, 'destroy'])->whereUuid('id')->middleware('permission:monitoring.monitor.delete')->name('monitors.destroy');

    // Alertas técnicas/operativas (capacidad, sincronización, SSL, presupuestos…).
    Route::get('alerts', [AlertController::class, 'index'])->middleware('permission:monitoring.alert.view')->name('alerts.index');
    Route::get('alerts/{id}', [AlertController::class, 'show'])->whereUuid('id')->middleware('permission:monitoring.alert.view')->name('alerts.show');
    Route::post('alerts/{id}/acknowledge', [AlertController::class, 'acknowledge'])->whereUuid('id')->middleware('permission:monitoring.alert.update')->name('alerts.acknowledge');
    Route::post('alerts/{id}/resolve', [AlertController::class, 'resolve'])->whereUuid('id')->middleware('permission:monitoring.alert.update')->name('alerts.resolve');

    Route::get('incidents', [IncidentController::class, 'index'])->middleware('permission:monitoring.incident.view')->name('incidents.index');
    Route::post('incidents', [IncidentController::class, 'store'])->middleware('permission:monitoring.incident.create')->name('incidents.store');
    Route::get('incidents/{id}', [IncidentController::class, 'show'])->whereUuid('id')->middleware('permission:monitoring.incident.view')->name('incidents.show');
    Route::patch('incidents/{id}', [IncidentController::class, 'update'])->whereUuid('id')->middleware('permission:monitoring.incident.update')->name('incidents.update');
    Route::post('incidents/{id}/status', [IncidentController::class, 'changeStatus'])->whereUuid('id')->middleware('permission:monitoring.incident.update')->name('incidents.status');
    Route::delete('incidents/{id}', [IncidentController::class, 'destroy'])->whereUuid('id')->middleware('permission:monitoring.incident.delete')->name('incidents.destroy');

    // Respaldos (modo manual): políticas y corridas.
    Route::get('backup-policies', [BackupPolicyController::class, 'index'])->middleware('permission:monitoring.backup_policy.view')->name('backup-policies.index');
    Route::post('backup-policies', [BackupPolicyController::class, 'store'])->middleware('permission:monitoring.backup_policy.create')->name('backup-policies.store');
    Route::get('backup-policies/{id}', [BackupPolicyController::class, 'show'])->whereUuid('id')->middleware('permission:monitoring.backup_policy.view')->name('backup-policies.show');
    Route::patch('backup-policies/{id}', [BackupPolicyController::class, 'update'])->whereUuid('id')->middleware('permission:monitoring.backup_policy.update')->name('backup-policies.update');
    Route::delete('backup-policies/{id}', [BackupPolicyController::class, 'destroy'])->whereUuid('id')->middleware('permission:monitoring.backup_policy.delete')->name('backup-policies.destroy');
    Route::get('backup-runs', [BackupRunController::class, 'index'])->middleware('permission:monitoring.backup_run.view')->name('backup-runs.index');
    Route::post('backup-runs', [BackupRunController::class, 'store'])->middleware('permission:monitoring.backup_run.create')->name('backup-runs.store');
    // Disparo bajo demanda (API del nodo o tarea asistida): ejecuta en el servidor → MFA reciente.
    Route::post('backup-policies/{id}/backup-now', [BackupRunController::class, 'trigger'])->whereUuid('id')->middleware(['permission:monitoring.backup_run.create', 'mfa.recent'])->name('backup-policies.backup-now');

    // Respaldos (modo automático): cuentas de la herramienta del nodo y sincronización por API.
    Route::get('backup-tool-accounts', [BackupToolAccountController::class, 'index'])->middleware('permission:monitoring.backup_tool_account.view')->name('backup-tool-accounts.index');
    Route::post('backup-tool-accounts', [BackupToolAccountController::class, 'store'])->middleware('permission:monitoring.backup_tool_account.create')->name('backup-tool-accounts.store');
    Route::get('backup-tool-accounts/{id}', [BackupToolAccountController::class, 'show'])->whereUuid('id')->middleware('permission:monitoring.backup_tool_account.view')->name('backup-tool-accounts.show');
    Route::patch('backup-tool-accounts/{id}', [BackupToolAccountController::class, 'update'])->whereUuid('id')->middleware('permission:monitoring.backup_tool_account.update')->name('backup-tool-accounts.update');
    Route::post('backup-tool-accounts/{id}/sync', [BackupToolAccountController::class, 'sync'])->whereUuid('id')->middleware('permission:monitoring.backup_tool_account.update')->name('backup-tool-accounts.sync');

    // Solicitudes de restauración (bandeja del operador).
    Route::get('restore-requests', [RestoreRequestController::class, 'index'])->middleware('permission:monitoring.restore_request.view')->name('restore-requests.index');
    Route::post('restore-requests', [RestoreRequestController::class, 'store'])->middleware(['permission:monitoring.restore_request.create', 'idempotency:optional'])->name('restore-requests.store');
    Route::get('restore-requests/{id}', [RestoreRequestController::class, 'show'])->whereUuid('id')->middleware('permission:monitoring.restore_request.view')->name('restore-requests.show');
    Route::post('restore-requests/{id}/approve', [RestoreRequestController::class, 'approve'])->whereUuid('id')->middleware('permission:monitoring.restore_request.approve')->name('restore-requests.approve');
    Route::post('restore-requests/{id}/reject', [RestoreRequestController::class, 'reject'])->whereUuid('id')->middleware('permission:monitoring.restore_request.approve')->name('restore-requests.reject');
    Route::post('restore-requests/{id}/cancel', [RestoreRequestController::class, 'cancel'])->whereUuid('id')->middleware('permission:monitoring.restore_request.update')->name('restore-requests.cancel');
    Route::post('restore-requests/{id}/start', [RestoreRequestController::class, 'start'])->whereUuid('id')->middleware('permission:monitoring.restore_request.update')->name('restore-requests.start');
    Route::post('restore-requests/{id}/complete', [RestoreRequestController::class, 'complete'])->whereUuid('id')->middleware('permission:monitoring.restore_request.update')->name('restore-requests.complete');
    Route::post('restore-requests/{id}/fail', [RestoreRequestController::class, 'fail'])->whereUuid('id')->middleware('permission:monitoring.restore_request.update')->name('restore-requests.fail');
});

// Portal del cliente: pide restaurar uno de sus servicios y sigue el estado.
Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    // Estado del servicio (incidentes públicos y mantenimientos de su proveedor).
    Route::get('status', [PortalStatusController::class, 'show'])->middleware('permission:portal.service.view')->name('status.show');

    // Respaldos del cliente: qué se respalda (políticas) y sus puntos de restauración (corridas).
    Route::get('backup-policies', [PortalBackupController::class, 'policies'])->middleware('permission:portal.restore_request.view')->name('backup-policies.index');
    Route::get('backup-runs', [PortalBackupController::class, 'runs'])->middleware('permission:portal.restore_request.view')->name('backup-runs.index');

    Route::get('restore-requests', [PortalRestoreRequestController::class, 'index'])->middleware('permission:portal.restore_request.view')->name('restore-requests.index');
    Route::post('restore-requests', [PortalRestoreRequestController::class, 'store'])->middleware(['permission:portal.restore_request.create', 'idempotency:optional'])->name('restore-requests.store');
    Route::get('restore-requests/{id}', [PortalRestoreRequestController::class, 'show'])->whereUuid('id')->middleware('permission:portal.restore_request.view')->name('restore-requests.show');
    Route::post('restore-requests/{id}/cancel', [PortalRestoreRequestController::class, 'cancel'])->whereUuid('id')->middleware('permission:portal.restore_request.update')->name('restore-requests.cancel');
});
