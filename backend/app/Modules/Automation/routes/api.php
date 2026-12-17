<?php

declare(strict_types=1);

use App\Modules\Automation\Http\Controllers\RichTextController;
use App\Modules\Automation\Http\Controllers\RichTextVersionController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::post('rich-text/sanitize', [RichTextController::class, 'sanitize'])->middleware('permission:automation.rich_text.view')->name('rich-text.sanitize');
    Route::post('rich-text/preview', [RichTextController::class, 'preview'])->middleware('permission:automation.rich_text.view')->name('rich-text.preview');
    Route::get('rich-text/variables', [RichTextController::class, 'variables'])->middleware('permission:automation.rich_text.view')->name('rich-text.variables');
    Route::post('rich-text/images', [RichTextController::class, 'image'])->middleware(['permission:automation.rich_text.create', 'idempotency:optional'])->name('rich-text.images');

    Route::get('rich-text-versions', [RichTextVersionController::class, 'index'])->middleware('permission:automation.rich_text_version.view')->name('rich-text-versions.index');
    Route::get('rich-text-versions/{id}', [RichTextVersionController::class, 'show'])->whereUuid('id')->middleware('permission:automation.rich_text_version.view')->name('rich-text-versions.show');
    Route::post('rich-text-versions/{id}/restore', [RichTextVersionController::class, 'restore'])->whereUuid('id')->middleware(['permission:automation.rich_text_version.create', 'idempotency:optional'])->name('rich-text-versions.restore');
});
