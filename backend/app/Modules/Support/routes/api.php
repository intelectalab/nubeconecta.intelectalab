<?php

declare(strict_types=1);

use App\Modules\Support\Http\Controllers\ComplaintController;
use App\Modules\Support\Http\Controllers\KbArticleController;
use App\Modules\Support\Http\Controllers\KbCategoryController;
use App\Modules\Support\Http\Controllers\Portal\PortalComplaintController;
use App\Modules\Support\Http\Controllers\Portal\PortalKbController;
use App\Modules\Support\Http\Controllers\Portal\PortalTicketController;
use App\Modules\Support\Http\Controllers\SlaPolicyController;
use App\Modules\Support\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    $crud = static function (string $path, string $controller, string $permission): void {
        Route::get($path, [$controller, 'index'])->middleware("permission:{$permission}.view")->name("{$path}.index");
        Route::post($path, [$controller, 'store'])->middleware(["permission:{$permission}.create", 'idempotency:optional'])->name("{$path}.store");
        Route::get("{$path}/{id}", [$controller, 'show'])->whereUuid('id')->middleware("permission:{$permission}.view")->name("{$path}.show");
        Route::patch("{$path}/{id}", [$controller, 'update'])->whereUuid('id')->middleware("permission:{$permission}.update")->name("{$path}.update");
        Route::delete("{$path}/{id}", [$controller, 'destroy'])->whereUuid('id')->middleware("permission:{$permission}.delete")->name("{$path}.destroy");
    };

    $crud('tickets', TicketController::class, 'helpdesk.ticket');
    Route::get('tickets/summary', [TicketController::class, 'summary'])->middleware('permission:helpdesk.ticket.view')->name('tickets.summary');
    Route::post('tickets/{id}/messages', [TicketController::class, 'addMessage'])->whereUuid('id')->middleware(['permission:helpdesk.ticket_message.create', 'idempotency:optional'])->name('tickets.messages.store');
    $crud('complaints', ComplaintController::class, 'complaints.complaint');
    Route::post('complaints/{id}/responses', [ComplaintController::class, 'addResponse'])->whereUuid('id')->middleware(['permission:complaints.complaint_response.create', 'idempotency:optional'])->name('complaints.responses.store');
    // Base de conocimientos / centro de ayuda (helpdesk.kb_*).
    $crud('kb-categories', KbCategoryController::class, 'helpdesk.kb_category');
    $crud('kb-articles', KbArticleController::class, 'helpdesk.kb_article');
    // Políticas de SLA y sus tiempos por prioridad (helpdesk.sla_policy.* / helpdesk.sla_target.update).
    $crud('sla-policies', SlaPolicyController::class, 'helpdesk.sla_policy');
    Route::put('sla-policies/{id}/targets', [SlaPolicyController::class, 'targets'])->whereUuid('id')->middleware('permission:helpdesk.sla_target.update')->name('sla-policies.targets');
});

Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::get('complaints', [PortalComplaintController::class, 'index'])->middleware('permission:portal.complaint.view')->name('complaints.index');
    Route::post('complaints', [PortalComplaintController::class, 'store'])->middleware(['permission:portal.complaint.create', 'idempotency:optional'])->name('complaints.store');
    Route::get('complaints/{id}', [PortalComplaintController::class, 'show'])->whereUuid('id')->middleware('permission:portal.complaint.view')->name('complaints.show');
    Route::get('tickets', [PortalTicketController::class, 'index'])->middleware('permission:portal.ticket.view')->name('tickets.index');
    Route::post('tickets', [PortalTicketController::class, 'store'])->middleware(['permission:portal.ticket.create', 'idempotency:optional'])->name('tickets.store');
    Route::get('tickets/{id}', [PortalTicketController::class, 'show'])->whereUuid('id')->middleware('permission:portal.ticket.view')->name('tickets.show');
    Route::post('tickets/{id}/messages', [PortalTicketController::class, 'addMessage'])->whereUuid('id')->middleware(['permission:portal.ticket.create', 'idempotency:optional'])->name('tickets.messages.store');
    // Centro de ayuda del cliente (solo lectura, artículos públicos publicados).
    Route::get('kb-articles', [PortalKbController::class, 'index'])->middleware('permission:portal.kb_article.view')->name('kb-articles.index');
    Route::get('kb-articles/{id}', [PortalKbController::class, 'show'])->whereUuid('id')->middleware('permission:portal.kb_article.view')->name('kb-articles.show');
});
