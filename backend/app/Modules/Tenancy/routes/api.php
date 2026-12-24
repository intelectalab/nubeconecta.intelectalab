<?php

declare(strict_types=1);

use App\Modules\Tenancy\Http\Controllers\PublicExchangeRateController;
use App\Modules\Tenancy\Http\Controllers\PublicPlatformStatusController;
use App\Modules\Tenancy\Http\Controllers\PublicSaasPlanController;
use App\Modules\Tenancy\Http\Controllers\MySubscriptionController;
use App\Modules\Tenancy\Http\Controllers\MyTenantDataExportController;
use App\Modules\Tenancy\Http\Controllers\MyTenantSupportTicketController;
use App\Modules\Tenancy\Http\Controllers\SaasPlanController;
use App\Modules\Tenancy\Http\Controllers\SaasSignupController;
use App\Modules\Tenancy\Http\Controllers\TenantController;
use App\Modules\Tenancy\Http\Controllers\TenantDomainController;
use App\Modules\Tenancy\Http\Controllers\TenantImpersonationController;
use App\Modules\Tenancy\Http\Controllers\TenantSubscriptionController;
use Illuminate\Support\Facades\Route;

/**
 * Gestión de la plataforma SaaS por el operador (multitenancy Fase 1).
 * `operator` restringe a la organización operadora; los permisos `tenancy.*`
 * los tiene solo el superadministrador (el admin los tiene denegados).
 */
Route::prefix('admin/tenancy')->name('admin.tenancy.')
    ->middleware(['hub.auth', 'user.type:staff', 'operator'])
    ->group(function (): void {
        Route::get('tenants', [TenantController::class, 'index'])->middleware('permission:tenancy.tenant.view')->name('tenants.index');
        Route::post('tenants', [TenantController::class, 'store'])->middleware(['permission:tenancy.tenant.create', 'idempotency:optional'])->name('tenants.store');
        Route::get('tenants/{id}', [TenantController::class, 'show'])->whereUuid('id')->middleware('permission:tenancy.tenant.view')->name('tenants.show');
        Route::post('tenants/{id}/suspend', [TenantController::class, 'suspend'])->whereUuid('id')->middleware(['permission:tenancy.tenant.update', 'mfa.recent'])->name('tenants.suspend');
        Route::post('tenants/{id}/activate', [TenantController::class, 'activate'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.activate');
        Route::post('tenants/{id}/cancel', [TenantController::class, 'cancel'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.cancel');
        Route::post('tenants/{id}/close', [TenantController::class, 'close'])->whereUuid('id')->middleware(['permission:tenancy.tenant.update', 'mfa.recent'])->name('tenants.close');
        Route::post('tenants/{id}/reactivate', [TenantController::class, 'reactivate'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.reactivate');
        Route::patch('tenants/{id}/plan', [TenantController::class, 'changePlan'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.plan');
        Route::post('tenants/{id}/renew', [TenantController::class, 'renew'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.renew');
        // Conceder/retirar una función fuera del plan (RN-TEN-022).
        Route::post('tenants/{id}/features', [TenantController::class, 'grantFeature'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.features.grant');
        Route::delete('tenants/{id}/features/{code}', [TenantController::class, 'revokeFeature'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.features.revoke');
        // Cobro SaaS (Fase 2): el operador fuerza el alta de la suscripción (cliente + servicio + factura) del inquilino.
        Route::post('tenants/{id}/subscribe', [TenantSubscriptionController::class, 'store'])->whereUuid('id')->middleware('permission:tenancy.tenant.update')->name('tenants.subscribe');
        // "Entrar a ver" el inquilino (solo lectura, superadmin): inicia/termina la vista.
        Route::post('tenants/{id}/impersonation', [TenantImpersonationController::class, 'start'])->whereUuid('id')->middleware('permission:tenancy.tenant.impersonate')->name('tenants.impersonation.start');
        Route::delete('impersonation', [TenantImpersonationController::class, 'stop'])->name('impersonation.stop');

        Route::get('plans', [SaasPlanController::class, 'index'])->middleware('permission:tenancy.plan.view')->name('plans.index');
        Route::post('plans', [SaasPlanController::class, 'store'])->middleware('permission:tenancy.plan.manage')->name('plans.store');
        Route::patch('plans/{id}', [SaasPlanController::class, 'update'])->whereUuid('id')->middleware('permission:tenancy.plan.manage')->name('plans.update');
        Route::post('plans/{id}/archive', [SaasPlanController::class, 'archive'])->whereUuid('id')->middleware('permission:tenancy.plan.manage')->name('plans.archive');
    });

/**
 * "Mi suscripción" del inquilino (M-TEN, Fase 2). Lo usa el staff del propio
 * inquilino (no la operadora), por eso NO lleva el middleware `operator`. La
 * cuenta se resuelve siempre por la organización del usuario autenticado. La
 * LECTURA (ver suscripción y descargar su factura) se gatea por `billing.invoice.view`;
 * las acciones que cambian de estado (suscribir, pagar) exigen además el permiso de
 * escritura `tenancy.tenant_subscription.update`, que el admin del inquilino tiene
 * (se le deniegan `tenancy.tenant.*` y `tenancy.plan.*`, no `tenant_subscription`).
 */
Route::prefix('admin/my-subscription')->name('admin.my-subscription.')
    ->middleware(['hub.auth', 'user.type:staff', 'permission:billing.invoice.view'])
    ->group(function (): void {
        Route::get('/', [MySubscriptionController::class, 'show'])->name('show');
        Route::get('invoices/{id}/document', [MySubscriptionController::class, 'document'])->whereUuid('id')->name('invoices.document');
        // Suscribir y pagar CAMBIAN de estado (alta de suscripción, cobro): exigen además el
        // permiso de escritura de la suscripción, no solo ver facturas (un rol de solo lectura
        // —p. ej. un contador— no debe poder suscribir ni pagar).
        Route::post('subscribe', [MySubscriptionController::class, 'subscribe'])->middleware(['permission:tenancy.tenant_subscription.update', 'idempotency:optional'])->name('subscribe');
        Route::post('pay', [MySubscriptionController::class, 'pay'])->middleware(['permission:tenancy.tenant_subscription.update', 'idempotency:optional'])->name('pay');
    });

/**
 * Soporte de NubeConecta al proveedor (P-TEN-06, historia 517). Lo usa el staff del
 * inquilino desde su propio panel (NO lleva `operator`): la cuenta se resuelve por su
 * organización y un usuario de la operadora recibe 404 (RN-TEN-018). Se gatea con los
 * permisos de cara al inquilino tenancy.tenant_support_ticket.view/create.
 */
Route::prefix('admin/tenancy/my-support-tickets')->name('admin.tenancy.my-support-tickets.')
    ->middleware(['hub.auth', 'user.type:staff'])
    ->group(function (): void {
        Route::get('/', [MyTenantSupportTicketController::class, 'index'])->middleware('permission:tenancy.tenant_support_ticket.view')->name('index');
        Route::post('/', [MyTenantSupportTicketController::class, 'store'])->middleware(['permission:tenancy.tenant_support_ticket.create', 'idempotency:optional'])->name('store');
        Route::get('{id}', [MyTenantSupportTicketController::class, 'show'])->whereUuid('id')->middleware('permission:tenancy.tenant_support_ticket.view')->name('show');
        Route::post('{id}/messages', [MyTenantSupportTicketController::class, 'messages'])->whereUuid('id')->middleware(['permission:tenancy.tenant_support_ticket.create', 'idempotency:optional'])->name('messages');
        Route::post('{id}/attachments', [MyTenantSupportTicketController::class, 'storeAttachment'])->whereUuid('id')->middleware(['permission:tenancy.tenant_support_ticket.create', 'idempotency:optional'])->name('attachments.store');
        Route::get('{id}/attachments/{fileId}', [MyTenantSupportTicketController::class, 'showAttachment'])->whereUuid('id')->whereUuid('fileId')->middleware('permission:tenancy.tenant_support_ticket.view')->name('attachments.show');
    });

/**
 * Dominios propios del inquilino (M-TEN, W6; RN-TEN-014). Autoservicio del staff del
 * inquilino (NO lleva `operator`): la cuenta se resuelve por su organización. Agregar
 * un dominio exige la función `custom_portal_domain` del plan (middleware `feature`).
 */
Route::prefix('admin/tenancy/tenant-domains')->name('admin.tenancy.tenant-domains.')
    ->middleware(['hub.auth', 'user.type:staff'])
    ->group(function (): void {
        Route::get('/', [TenantDomainController::class, 'index'])->middleware('permission:tenancy.tenant_domain.view')->name('index');
        Route::post('/', [TenantDomainController::class, 'store'])->middleware(['permission:tenancy.tenant_domain.create', 'feature:custom_portal_domain', 'idempotency:optional'])->name('store');
        Route::post('{id}/verify', [TenantDomainController::class, 'verify'])->whereUuid('id')->middleware('permission:tenancy.tenant_domain.update')->name('verify');
        Route::delete('{id}', [TenantDomainController::class, 'destroy'])->whereUuid('id')->middleware('permission:tenancy.tenant_domain.delete')->name('destroy');
    });

/**
 * API pública para la web comercial nubeconecta.com (M-TEN, F1). No usa permisos.
 * Las rutas que escriben exigen el token de servicio (habilidad saas:signup); las
 * abiertas se limitan por IP. El token firmado del correo es la credencial de
 * verify-email.
 */
Route::prefix('public/saas')->name('public.saas.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('plans', [PublicSaasPlanController::class, 'index'])->name('plans.index');
    Route::post('signups/verify-email', [SaasSignupController::class, 'verifyEmail'])->middleware('throttle:tenancy-signup')->name('signups.verify-email');

    Route::middleware('saas.service_token')->group(function (): void {
        Route::get('subdomain-availability', [SaasSignupController::class, 'subdomainAvailability'])->name('subdomain-availability');
        Route::post('signups', [SaasSignupController::class, 'store'])->middleware(['idempotency:optional', 'throttle:tenancy-signup'])->name('signups.store');
    });
});

Route::prefix('public')->name('public.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('platform-status', [PublicPlatformStatusController::class, 'show'])->name('platform-status');
    Route::get('exchange-rates/latest', [PublicExchangeRateController::class, 'latest'])->name('exchange-rates.latest');
});

/**
 * Descarga de la exportación de datos del inquilino cancelado (RN-TEN-010, Tramo 3).
 * Autoservicio del staff del inquilino (NO lleva `operator`); la cuenta se resuelve por su organización.
 */
Route::prefix('admin/tenancy/my-subscription')->name('admin.tenancy.my-subscription.')
    ->middleware(['hub.auth', 'user.type:staff'])
    ->group(function (): void {
        Route::get('data-export', [MyTenantDataExportController::class, 'download'])->middleware('permission:tenancy.tenant_subscription.export')->name('data-export');
        // Autoservicio del inquilino (H4): cambiar de plan y programar la cancelación al fin del periodo.
        Route::patch('/', [MySubscriptionController::class, 'changePlan'])->middleware(['permission:tenancy.tenant_subscription.update', 'idempotency:optional'])->name('change-plan');
        Route::post('cancel', [MySubscriptionController::class, 'cancel'])->middleware(['permission:tenancy.tenant_subscription.update', 'idempotency:optional'])->name('cancel');
    });
