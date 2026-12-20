<?php

declare(strict_types=1);

use App\Modules\Automation\Http\Controllers\OutboundWebhookDeliveryController;
use App\Modules\Automation\Http\Controllers\RichTextController;
use App\Modules\Automation\Http\Controllers\RichTextVersionController;
use App\Modules\Automation\Http\Controllers\WebhookEndpointController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::post('rich-text/sanitize', [RichTextController::class, 'sanitize'])->middleware('permission:automation.rich_text.view')->name('rich-text.sanitize');
    Route::post('rich-text/preview', [RichTextController::class, 'preview'])->middleware('permission:automation.rich_text.view')->name('rich-text.preview');
    Route::get('rich-text/variables', [RichTextController::class, 'variables'])->middleware('permission:automation.rich_text.view')->name('rich-text.variables');
    Route::post('rich-text/images', [RichTextController::class, 'image'])->middleware(['permission:automation.rich_text.create', 'idempotency:optional'])->name('rich-text.images');

    Route::get('rich-text-versions', [RichTextVersionController::class, 'index'])->middleware('permission:automation.rich_text_version.view')->name('rich-text-versions.index');
    Route::get('rich-text-versions/{id}', [RichTextVersionController::class, 'show'])->whereUuid('id')->middleware('permission:automation.rich_text_version.view')->name('rich-text-versions.show');
    Route::post('rich-text-versions/{id}/restore', [RichTextVersionController::class, 'restore'])->whereUuid('id')->middleware(['permission:automation.rich_text_version.create', 'idempotency:optional'])->name('rich-text-versions.restore');

    // Webhooks salientes (P-AUT-05): función del plan outbound_webhooks (el operador la tiene).
    Route::middleware('feature:outbound_webhooks')->group(function (): void {
        Route::get('webhook-endpoints', [WebhookEndpointController::class, 'index'])->middleware('permission:automation.webhook_endpoint.view')->name('webhook-endpoints.index');
        Route::post('webhook-endpoints', [WebhookEndpointController::class, 'store'])->middleware(['permission:automation.webhook_endpoint.create', 'idempotency:optional'])->name('webhook-endpoints.store');
        Route::get('webhook-endpoints/{id}', [WebhookEndpointController::class, 'show'])->whereUuid('id')->middleware('permission:automation.webhook_endpoint.view')->name('webhook-endpoints.show');
        Route::patch('webhook-endpoints/{id}', [WebhookEndpointController::class, 'update'])->whereUuid('id')->middleware('permission:automation.webhook_endpoint.update')->name('webhook-endpoints.update');
        Route::delete('webhook-endpoints/{id}', [WebhookEndpointController::class, 'destroy'])->whereUuid('id')->middleware('permission:automation.webhook_endpoint.delete')->name('webhook-endpoints.destroy');
        Route::post('webhook-endpoints/{id}/rotate-secret', [WebhookEndpointController::class, 'rotateSecret'])->whereUuid('id')->middleware(['permission:automation.webhook_endpoint.update', 'idempotency:optional'])->name('webhook-endpoints.rotate-secret');
        Route::post('webhook-endpoints/{id}/test', [WebhookEndpointController::class, 'test'])->whereUuid('id')->middleware(['permission:automation.webhook_endpoint.update', 'idempotency:optional'])->name('webhook-endpoints.test');

        Route::get('outbound-webhook-deliveries', [OutboundWebhookDeliveryController::class, 'index'])->middleware('permission:automation.outbound_webhook_delivery.view')->name('outbound-webhook-deliveries.index');
        Route::get('outbound-webhook-deliveries/{id}', [OutboundWebhookDeliveryController::class, 'show'])->whereUuid('id')->middleware('permission:automation.outbound_webhook_delivery.view')->name('outbound-webhook-deliveries.show');
        Route::post('outbound-webhook-deliveries/{id}/retry', [OutboundWebhookDeliveryController::class, 'retry'])->whereUuid('id')->middleware(['permission:automation.outbound_webhook_delivery.update', 'idempotency:optional'])->name('outbound-webhook-deliveries.retry');
    });
});
