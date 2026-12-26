<?php

declare(strict_types=1);

use App\Modules\Support\Http\Controllers\ComplaintController;
use App\Modules\Support\Http\Controllers\InboundMailController;
use App\Modules\Support\Http\Controllers\KbArticleController;
use App\Modules\Support\Http\Controllers\KbCategoryController;
use App\Modules\Support\Http\Controllers\MacroController;
use App\Modules\Support\Http\Controllers\Portal\PortalComplaintController;
use App\Modules\Support\Http\Controllers\Portal\PortalKbController;
use App\Modules\Support\Http\Controllers\Portal\PortalPrivacyRequestController;
use App\Modules\Support\Http\Controllers\Portal\PortalTicketController;
use App\Modules\Support\Http\Controllers\PrivacyRequestController;
use App\Modules\Support\Http\Controllers\SlaPolicyController;
use App\Modules\Support\Http\Controllers\TicketController;
use App\Modules\Support\Http\Controllers\TicketExportController;
use Illuminate\Support\Facades\Route;

// Webhook público de correo entrante (Elastic Email): sin sesión; token secreto en
// la URL (?token=) o cabecera X-Inbound-Token. Convierte el correo en ticket/respuesta.
Route::post('webhooks/inbound-mail', InboundMailController::class)->middleware('throttle:120,1')->name('webhooks.inbound-mail');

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
    Route::post('tickets/exports', TicketExportController::class)->middleware(['permission:helpdesk.ticket.export', 'idempotency:optional'])->name('tickets.exports.store');
    // Macros de respuesta (respuestas enlatadas) que el agente inserta al responder un ticket (helpdesk.macro.*).
    $crud('macros', MacroController::class, 'helpdesk.macro');
    Route::post('tickets/{id}/messages', [TicketController::class, 'addMessage'])->whereUuid('id')->middleware(['permission:helpdesk.ticket_message.create', 'idempotency:optional'])->name('tickets.messages.store');
    // Vínculos con servicios y dominios, y conversión en tarea (P-HLP-02/03).
    Route::get('tickets/{id}/links', [TicketController::class, 'links'])->whereUuid('id')->middleware('permission:helpdesk.ticket_link.view')->name('tickets.links.index');
    Route::post('tickets/{id}/links', [TicketController::class, 'addLink'])->whereUuid('id')->middleware('permission:helpdesk.ticket_link.create')->name('tickets.links.store');
    Route::delete('tickets/{id}/links/{linkId}', [TicketController::class, 'removeLink'])->whereUuid(['id', 'linkId'])->middleware('permission:helpdesk.ticket_link.delete')->name('tickets.links.destroy');
    Route::post('tickets/{id}/create-task', [TicketController::class, 'createTask'])->whereUuid('id')->middleware(['permission:work.task.create', 'idempotency:optional'])->name('tickets.create-task');
    $crud('complaints', ComplaintController::class, 'complaints.complaint');
    Route::post('complaints/{id}/responses', [ComplaintController::class, 'addResponse'])->whereUuid('id')->middleware(['permission:complaints.complaint_response.create', 'idempotency:optional'])->name('complaints.responses.store');
    // Solicitudes ARCO del titular de datos (Ley 29733): registro, verificación de identidad, respuesta/rechazo. Sin baja (no se borran).
    Route::get('privacy-requests', [PrivacyRequestController::class, 'index'])->middleware('permission:complaints.privacy_request.view')->name('privacy-requests.index');
    Route::post('privacy-requests', [PrivacyRequestController::class, 'store'])->middleware(['permission:complaints.privacy_request.create', 'idempotency:optional'])->name('privacy-requests.store');
    Route::get('privacy-requests/{id}', [PrivacyRequestController::class, 'show'])->whereUuid('id')->middleware('permission:complaints.privacy_request.view')->name('privacy-requests.show');
    Route::post('privacy-requests/{id}/verify-identity', [PrivacyRequestController::class, 'verifyIdentity'])->whereUuid('id')->middleware('permission:complaints.privacy_request.update')->name('privacy-requests.verify-identity');
    Route::post('privacy-requests/{id}/answer', [PrivacyRequestController::class, 'answer'])->whereUuid('id')->middleware('permission:complaints.privacy_request.update')->name('privacy-requests.answer');
    Route::post('privacy-requests/{id}/reject', [PrivacyRequestController::class, 'reject'])->whereUuid('id')->middleware('permission:complaints.privacy_request.update')->name('privacy-requests.reject');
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
    // Solicitudes ARCO del titular de datos (Ley 29733).
    Route::get('privacy-requests', [PortalPrivacyRequestController::class, 'index'])->middleware('permission:portal.privacy_request.view')->name('privacy-requests.index');
    Route::post('privacy-requests', [PortalPrivacyRequestController::class, 'store'])->middleware(['permission:portal.privacy_request.create', 'idempotency:optional'])->name('privacy-requests.store');
    Route::get('privacy-requests/{id}', [PortalPrivacyRequestController::class, 'show'])->whereUuid('id')->middleware('permission:portal.privacy_request.view')->name('privacy-requests.show');
    Route::get('tickets', [PortalTicketController::class, 'index'])->middleware('permission:portal.ticket.view')->name('tickets.index');
    Route::get('tickets/summary', [PortalTicketController::class, 'summary'])->middleware('permission:portal.ticket.view')->name('tickets.summary');
    Route::post('tickets', [PortalTicketController::class, 'store'])->middleware(['permission:portal.ticket.create', 'idempotency:optional'])->name('tickets.store');
    Route::get('tickets/{id}', [PortalTicketController::class, 'show'])->whereUuid('id')->middleware('permission:portal.ticket.view')->name('tickets.show');
    Route::post('tickets/{id}/messages', [PortalTicketController::class, 'addMessage'])->whereUuid('id')->middleware(['permission:portal.ticket.create', 'idempotency:optional'])->name('tickets.messages.store');
    // Centro de ayuda del cliente (solo lectura, artículos públicos publicados).
    Route::get('kb-articles', [PortalKbController::class, 'index'])->middleware('permission:portal.kb_article.view')->name('kb-articles.index');
    Route::get('kb-articles/{id}', [PortalKbController::class, 'show'])->whereUuid('id')->middleware('permission:portal.kb_article.view')->name('kb-articles.show');
});
