<?php

declare(strict_types=1);

use App\Modules\Domains\Http\Controllers\DomainContactController;
use App\Modules\Domains\Http\Controllers\DomainController;
use App\Modules\Domains\Http\Controllers\DomainImportController;
use App\Modules\Domains\Http\Controllers\DomainOperationController;
use App\Modules\Domains\Http\Controllers\DomainRegistrationController;
use App\Modules\Domains\Http\Controllers\Portal\PortalDomainController;
use App\Modules\Domains\Http\Controllers\Portal\PortalDomainNameserverController;
use App\Modules\Domains\Http\Controllers\Portal\PortalDomainOperationController;
use App\Modules\Domains\Http\Controllers\PublicDomainOperationController;
use App\Modules\Domains\Http\Controllers\PublicWhoisController;
use App\Modules\Domains\Http\Controllers\WhoisController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo Domains (M-DOM, fase 1: dominios en modo manual), cargadas por
| DomainsServiceProvider bajo /api/v1 con el grupo `api` (nombres api.v1.*).
*/

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff', 'throttle:120,1'])->group(function (): void {
    Route::get('domains', [DomainController::class, 'index'])->middleware('permission:domains.domain.view')->name('domains.index');
    Route::get('domains/summary', [DomainController::class, 'summary'])->middleware('permission:domains.domain.view')->name('domains.summary');
    // WHOIS propio: consulta interna (permiso en el controlador: Soporte o Ventas) y uso del buscador de las webs.
    Route::get('whois', [WhoisController::class, 'search'])->middleware('throttle:30,1')->name('whois.search');
    Route::get('whois-lookups', [WhoisController::class, 'lookups'])->middleware('permission:domains.whois_lookup.view')->name('whois-lookups.index');
    Route::post('domains', [DomainController::class, 'store'])->middleware(['permission:domains.domain.create', 'idempotency:optional'])->name('domains.store');
    Route::get('domains/{id}', [DomainController::class, 'show'])->whereUuid('id')->middleware('permission:domains.domain.view')->name('domains.show');
    Route::patch('domains/{id}', [DomainController::class, 'update'])->whereUuid('id')->middleware('permission:domains.domain.update')->name('domains.update');
    Route::delete('domains/{id}', [DomainController::class, 'destroy'])->whereUuid('id')->middleware('permission:domains.domain.delete')->name('domains.destroy');
    Route::post('domains/{id}/renew', [DomainController::class, 'renew'])->whereUuid('id')->middleware(['permission:domains.domain.update', 'idempotency:optional'])->name('domains.renew');
    Route::post('domains/{id}/nameservers', [DomainController::class, 'nameservers'])->whereUuid('id')->middleware(['permission:domains.domain.update', 'idempotency:optional'])->name('domains.nameservers');

    // Registro de los dominios comprados en línea (estado, reintento y registro hecho a mano).
    Route::get('orders/{id}/domain-registrations', [DomainRegistrationController::class, 'index'])->whereUuid('id')->middleware('permission:orders.order.view')->name('orders.domain-registrations.index');
    Route::post('orders/{id}/domain-registrations/{item}/retry', [DomainRegistrationController::class, 'retry'])->whereUuid(['id', 'item'])->middleware(['permission:orders.provisioning_run.create', 'idempotency:optional'])->name('orders.domain-registrations.retry');
    Route::post('orders/{id}/domain-registrations/{item}/complete', [DomainRegistrationController::class, 'complete'])->whereUuid(['id', 'item'])->middleware(['permission:orders.provisioning_run.create', 'permission:domains.domain.create', 'idempotency:optional'])->name('orders.domain-registrations.complete');

    Route::post('provider-accounts/{id}/import-domains', [DomainImportController::class, 'store'])->whereUuid('id')->middleware(['permission:domains.domain.create', 'idempotency:optional'])->name('provider-accounts.import-domains');

    Route::get('domains/{id}/contacts', [DomainContactController::class, 'index'])->whereUuid('id')->middleware('permission:domains.domain_contact.view')->name('domains.contacts.index');
    Route::post('domains/{id}/contacts', [DomainContactController::class, 'store'])->whereUuid('id')->middleware(['permission:domains.domain_contact.update', 'idempotency:optional'])->name('domains.contacts.store');
    Route::patch('domains/{id}/contacts/{contact}', [DomainContactController::class, 'update'])->whereUuid('id')->whereUuid('contact')->middleware(['permission:domains.domain_contact.update', 'permission:domains.domain_contact.view'])->name('domains.contacts.update');
    Route::delete('domains/{id}/contacts/{contact}', [DomainContactController::class, 'destroy'])->whereUuid('id')->whereUuid('contact')->middleware('permission:domains.domain_contact.update')->name('domains.contacts.destroy');

    // Operaciones de dominio (DOM): cola de soporte y solicitud desde el panel.
    Route::get('domain-operations', [DomainOperationController::class, 'index'])->middleware('permission:domains.operation.view')->name('domain-operations.index');
    Route::get('domain-operations/{id}', [DomainOperationController::class, 'show'])->whereUuid('id')->middleware('permission:domains.operation.view')->name('domain-operations.show');
    Route::post('domains/{id}/operations', [DomainOperationController::class, 'store'])->whereUuid('id')->middleware(['permission:domains.operation.create', 'idempotency'])->name('domain-operations.store');
    Route::post('domain-operations/{id}/approve', [DomainOperationController::class, 'approve'])->whereUuid('id')->middleware(['permission:domains.operation.approve', 'idempotency:optional'])->name('domain-operations.approve');
    Route::post('domain-operations/{id}/complete', [DomainOperationController::class, 'complete'])->whereUuid('id')->middleware(['permission:domains.operation.approve', 'idempotency:optional'])->name('domain-operations.complete');
    Route::post('domain-operations/{id}/reject', [DomainOperationController::class, 'reject'])->whereUuid('id')->middleware('permission:domains.operation.approve')->name('domain-operations.reject');
    Route::post('domain-operations/{id}/cancel', [DomainOperationController::class, 'cancel'])->whereUuid('id')->middleware('permission:domains.operation.create')->name('domain-operations.cancel');
});

// Búsqueda de dominio de las webs (`[hub_whois]` y widget): autentica el token del sitio.
Route::get('public/wp/whois', [PublicWhoisController::class, 'show'])->middleware(['wp.site', 'throttle:wp-plugin'])->name('public.wp.whois');

// Portal del cliente: sus propios dominios (solo lectura).
Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::get('domains', [PortalDomainController::class, 'index'])->middleware('permission:portal.domain.view')->name('domains.index');
    // P1: cambiar los servidores DNS es una operación de dominio (solo cliente administrador), no una lectura;
    // exige portal.domain_operation.create, que customer_user tiene denegado (el OpenAPI ya lo declara así).
    Route::post('domains/{id}/nameservers', [PortalDomainNameserverController::class, 'update'])->whereUuid('id')->middleware(['permission:portal.domain_operation.create', 'idempotency:optional'])->name('domains.nameservers');
    Route::get('domains/{id}', [PortalDomainController::class, 'show'])->whereUuid('id')->middleware('permission:portal.domain.view')->name('domains.show');

    // Operaciones de dominio del cliente (PRT): "mis solicitudes", pedir y cancelar.
    Route::get('domain-operations', [PortalDomainOperationController::class, 'index'])->middleware('permission:portal.domain_operation.view')->name('domain-operations.index');
    Route::post('domains/{id}/operations', [PortalDomainOperationController::class, 'store'])->whereUuid('id')->middleware(['permission:portal.domain_operation.create', 'idempotency'])->name('domain-operations.store');
    Route::post('domain-operations/{id}/cancel', [PortalDomainOperationController::class, 'cancel'])->whereUuid('id')->middleware('permission:portal.domain_operation.create')->name('domain-operations.cancel');
});

// Confirmación pública por token de un solo uso (sin sesión; RN-DOM-002).
Route::prefix('public')->name('public.')->middleware('throttle:60,1')->group(function (): void {
    Route::post('domain-operations/confirm', [PublicDomainOperationController::class, 'confirm'])->name('domain-operations.confirm');
});
