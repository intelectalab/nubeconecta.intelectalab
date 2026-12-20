<?php

declare(strict_types=1);

use App\Modules\Work\Http\Controllers\TaskController;
use App\Modules\Work\Http\Controllers\WorkMilestoneController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('tasks', [TaskController::class, 'index'])->middleware('permission:work.task.view')->name('tasks.index');
    Route::get('tasks/summary', [TaskController::class, 'summary'])->middleware('permission:work.task.view')->name('tasks.summary');
    Route::post('tasks', [TaskController::class, 'store'])->middleware(['permission:work.task.create', 'idempotency:optional'])->name('tasks.store');
    Route::get('tasks/{id}', [TaskController::class, 'show'])->whereUuid('id')->middleware('permission:work.task.view')->name('tasks.show');
    Route::patch('tasks/{id}', [TaskController::class, 'update'])->whereUuid('id')->middleware('permission:work.task.update')->name('tasks.update');
    Route::post('tasks/{id}/status', [TaskController::class, 'changeStatus'])->whereUuid('id')->middleware('permission:work.task.update')->name('tasks.status');
    Route::post('tasks/{id}/assign', [TaskController::class, 'assign'])->whereUuid('id')->middleware('permission:work.task.update')->name('tasks.assign');
    Route::post('tasks/{id}/approve', [TaskController::class, 'approve'])->whereUuid('id')->middleware('permission:work.task.approve')->name('tasks.approve');
    Route::delete('tasks/{id}', [TaskController::class, 'destroy'])->whereUuid('id')->middleware('permission:work.task.delete')->name('tasks.destroy');
    Route::get('work-projects/{id}/milestones', [WorkMilestoneController::class, 'index'])->whereUuid('id')->middleware('permission:work.work_milestone.view')->name('work-milestones.index');
    Route::post('work-milestones/{id}/activate', [WorkMilestoneController::class, 'activate'])->whereUuid('id')->middleware(['permission:work.work_milestone.update', 'idempotency:optional'])->name('work-milestones.activate');
    Route::post('work-milestones/{id}/deliver', [WorkMilestoneController::class, 'deliver'])->whereUuid('id')->middleware(['permission:work.work_milestone.update', 'idempotency:optional'])->name('work-milestones.deliver');
    Route::post('work-milestones/{id}/skip', [WorkMilestoneController::class, 'skip'])->whereUuid('id')->middleware(['permission:work.work_milestone.update', 'idempotency:optional'])->name('work-milestones.skip');
    Route::post('work-milestones/{id}/accept', [WorkMilestoneController::class, 'accept'])->whereUuid('id')->middleware(['permission:work.work_milestone.accept', 'idempotency:optional'])->name('work-milestones.accept');
});
