<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\BillingAlignmentController;
use App\Modules\Billing\Http\Controllers\CashflowController;
use App\Modules\Billing\Http\Controllers\CollectionsController;
use App\Modules\Billing\Http\Controllers\CouponController;
use App\Modules\Billing\Http\Controllers\EInvoiceSubmissionController;
use App\Modules\Billing\Http\Controllers\EInvoiceWebhookController;
use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\MercadoPagoWebhookController;
use App\Modules\Billing\Http\Controllers\ManualInvoiceController;
use App\Modules\Billing\Http\Controllers\NoteController;
use App\Modules\Billing\Http\Controllers\PaymentController;
use App\Modules\Billing\Http\Controllers\PaymentPromiseController;
use App\Modules\Billing\Http\Controllers\Portal\PortalCardPaymentController;
use App\Modules\Billing\Http\Controllers\Portal\PortalInvoiceController;
use App\Modules\Billing\Http\Controllers\Portal\PortalPaymentController;
use App\Modules\Billing\Http\Controllers\Portal\PortalSummaryController;
use App\Modules\Billing\Http\Controllers\RefundController;
use App\Modules\Billing\Http\Controllers\SettlementController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo Billing (M-BIL, franja MVP) bajo /api/v1. Emitir y anular
| exigen Idempotency-Key (M-BIL §4.2); anular exige motivo. Pagos, vouchers
| y cobranza: ver README.
*/

Route::prefix('admin')->name('admin.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('permission:billing.invoice.view')->name('invoices.index');
    Route::get('invoices/summary', [InvoiceController::class, 'summary'])->middleware('permission:billing.invoice.view')->name('invoices.summary');
    Route::get('invoices/{id}', [InvoiceController::class, 'show'])->whereUuid('id')->middleware('permission:billing.invoice.view')->name('invoices.show');
    Route::get('invoices/{id}/document', [InvoiceController::class, 'document'])->whereUuid('id')->middleware('permission:billing.invoice.view')->name('invoices.document');
    // Factura o boleta manual (P-BIL-04): borrador o emitida de una vez (`issue=true`).
    Route::post('invoices', [ManualInvoiceController::class, 'store'])->middleware(['permission:billing.invoice.create', 'idempotency'])->name('invoices.store');
    Route::post('invoices/{id}/issue', [InvoiceController::class, 'issue'])->whereUuid('id')->middleware(['permission:billing.invoice.issue', 'idempotency'])->name('invoices.issue');
    Route::post('invoices/{id}/void', [InvoiceController::class, 'void'])->whereUuid('id')->middleware(['permission:billing.invoice.void', 'idempotency'])->name('invoices.void');
    // Envío a SUNAT: historial, reenvío con el mismo número y copia propia del XML, CDR y PDF (RN-BIL-021).
    Route::get('einvoice-submissions', [EInvoiceSubmissionController::class, 'index'])->middleware('permission:billing.einvoice_submission.view')->name('einvoice-submissions.index');
    Route::get('einvoice-submissions/{id}', [EInvoiceSubmissionController::class, 'show'])->whereUuid('id')->middleware('permission:billing.einvoice_submission.view')->name('einvoice-submissions.show');
    Route::post('einvoice-submissions/{id}/retry', [EInvoiceSubmissionController::class, 'retry'])->whereUuid('id')->middleware(['permission:billing.invoice.issue', 'idempotency'])->name('einvoice-submissions.retry');
    Route::post('invoices/{id}/einvoice/retry', [EInvoiceSubmissionController::class, 'retryInvoice'])->whereUuid('id')->middleware(['permission:billing.invoice.issue', 'idempotency'])->name('invoices.einvoice.retry');
    Route::get('invoices/{id}/einvoice/{kind}', [EInvoiceSubmissionController::class, 'file'])->whereUuid('id')->whereIn('kind', ['xml', 'cdr', 'pdf'])->middleware('permission:billing.invoice.view')->name('invoices.einvoice.file');

    // Notas de crédito y débito enlazadas (RN-BIL-017): el comprobante emitido no se edita.
    Route::post('invoices/{id}/credit-notes', [NoteController::class, 'credit'])->whereUuid('id')->middleware(['permission:billing.invoice.create', 'idempotency'])->name('invoices.credit-notes.store');
    Route::post('invoices/{id}/debit-notes', [NoteController::class, 'debit'])->whereUuid('id')->middleware(['permission:billing.invoice.create', 'idempotency'])->name('invoices.debit-notes.store');

    // Alineación a la fecha única de facturación (RN-BIL-067): vista previa y aplicación.
    Route::post('customers/{id}/billing-alignment/preview', [BillingAlignmentController::class, 'preview'])->whereUuid('id')->middleware('permission:billing.invoice.view')->name('customers.billing-alignment.preview');
    Route::post('customers/{id}/billing-alignment', [BillingAlignmentController::class, 'align'])->whereUuid('id')->middleware(['permission:billing.invoice.create', 'idempotency'])->name('customers.billing-alignment.align');

    // Pagos (P-BIL-05..08): registrar, validar, rechazar y anular con Idempotency-Key.
    Route::get('payment-methods', [PaymentController::class, 'methods'])->middleware('permission:billing.payment.create')->name('payment-methods.index');
    Route::get('payments', [PaymentController::class, 'index'])->middleware('permission:billing.payment.view')->name('payments.index');
    Route::post('payments', [PaymentController::class, 'store'])->middleware(['permission:billing.payment.create', 'idempotency'])->name('payments.store');
    Route::get('payments/{id}', [PaymentController::class, 'show'])->whereUuid('id')->middleware('permission:billing.payment.view')->name('payments.show');
    Route::get('payments/{id}/proof', [PaymentController::class, 'proof'])->whereUuid('id')->middleware('permission:billing.payment.view')->name('payments.proof');
    Route::post('payments/{id}/validate', [PaymentController::class, 'validatePayment'])->whereUuid('id')->middleware(['permission:billing.payment.validate', 'idempotency'])->name('payments.validate');
    Route::post('payments/{id}/reject', [PaymentController::class, 'reject'])->whereUuid('id')->middleware(['permission:billing.payment.validate', 'idempotency'])->name('payments.reject');
    Route::post('payments/{id}/void', [PaymentController::class, 'void'])->whereUuid('id')->middleware(['permission:billing.payment.validate', 'idempotency'])->name('payments.void');
    // Reembolso total de un cobro con tarjeta (franja 1): exige MFA reciente además del permiso.
    Route::post('payments/{id}/refunds', [RefundController::class, 'store'])->whereUuid('id')->middleware(['permission:billing.refund.authorize', 'mfa.recent', 'idempotency'])->name('payments.refunds.store');

    // Conciliación de la liquidación de la pasarela (settlement). Ver = billing.payment.view;
    // importar/conciliar = billing.payment.validate (cubre «confirmar conciliaciones»).
    Route::get('settlements', [SettlementController::class, 'index'])->middleware('permission:billing.payment.view')->name('settlements.index');
    Route::get('settlements/summary', [SettlementController::class, 'summary'])->middleware('permission:billing.payment.view')->name('settlements.summary');
    Route::post('settlements/import', [SettlementController::class, 'import'])->middleware(['permission:billing.payment.validate', 'idempotency:optional'])->name('settlements.import');

    // Cupones / promociones (billing.coupon.*): el canje vive en el checkout, no aquí.
    Route::get('coupons', [CouponController::class, 'index'])->middleware('permission:billing.coupon.view')->name('coupons.index');
    Route::post('coupons', [CouponController::class, 'store'])->middleware('permission:billing.coupon.create')->name('coupons.store');
    Route::get('coupons/{id}', [CouponController::class, 'show'])->whereUuid('id')->middleware('permission:billing.coupon.view')->name('coupons.show');
    Route::patch('coupons/{id}', [CouponController::class, 'update'])->whereUuid('id')->middleware('permission:billing.coupon.update')->name('coupons.update');
    Route::delete('coupons/{id}', [CouponController::class, 'destroy'])->whereUuid('id')->middleware('permission:billing.coupon.delete')->name('coupons.destroy');

    // Flujo facturado vs. cobrado (gráfico de Inicio); org-wide.
    Route::get('billing/cashflow', CashflowController::class)->middleware(['permission:billing.invoice.view', 'throttle:60,1'])->name('billing.cashflow');

    // Cobranza (P-BIL-01/12).
    Route::get('collections/aging', [CollectionsController::class, 'aging'])->middleware('permission:billing.invoice.view')->name('collections.aging');
    Route::get('collections/dunning-events', [CollectionsController::class, 'dunningEvents'])->middleware('permission:billing.dunning_event.view')->name('collections.dunning-events');

    // Compromisos de pago (seguimiento de cobranza; no afectan mora ni suspensión, D-04).
    Route::get('collections/promises', [PaymentPromiseController::class, 'index'])->middleware('permission:billing.payment_promise.view')->name('collections.promises.index');
    Route::post('collections/promises', [PaymentPromiseController::class, 'store'])->middleware(['permission:billing.payment_promise.create', 'idempotency:optional'])->name('collections.promises.store');
    Route::post('collections/promises/{id}/resolve', [PaymentPromiseController::class, 'resolve'])->whereUuid('id')->middleware('permission:billing.payment_promise.update')->name('collections.promises.resolve');
});

Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::get('invoices', [PortalInvoiceController::class, 'index'])->middleware('permission:portal.invoice.view')->name('invoices.index');
    Route::get('invoices/{id}', [PortalInvoiceController::class, 'show'])->whereUuid('id')->middleware('permission:portal.invoice.view')->name('invoices.show');
    Route::get('invoices/{id}/document', [PortalInvoiceController::class, 'document'])->whereUuid('id')->middleware('permission:portal.invoice.view')->name('invoices.document');
    Route::post('invoices/{id}/vouchers', [PortalPaymentController::class, 'submitVoucher'])->whereUuid('id')->middleware(['permission:portal.payment.create', 'idempotency'])->name('invoices.vouchers.store');
    // Pago con tarjeta (Mercado Pago Checkout Pro): intento con Idempotency-Key, retorno que consulta a la pasarela.
    Route::post('invoices/{id}/card-payment', [PortalCardPaymentController::class, 'store'])->whereUuid('id')->middleware(['permission:portal.payment.create', 'idempotency', 'throttle:card-start'])->name('invoices.card-payment.store');
    Route::post('card-payments', [PortalCardPaymentController::class, 'storeBatch'])->middleware(['permission:portal.payment.create', 'idempotency', 'throttle:card-start'])->name('card-payments.store');
    Route::get('card-payments/{id}',[PortalCardPaymentController::class, 'show'])->whereUuid('id')->middleware('permission:portal.payment.view')->name('card-payments.show');
    Route::post('card-payments/{id}/confirm', [PortalCardPaymentController::class, 'confirm'])->whereUuid('id')->middleware(['permission:portal.payment.view', 'throttle:card-confirm'])->name('card-payments.confirm');

    Route::get('summary', PortalSummaryController::class)->middleware('permission:portal.account.view')->name('summary');
    Route::get('payment-methods', [PortalPaymentController::class, 'methods'])->middleware('permission:portal.payment.view')->name('payment-methods.index');
    Route::get('payments', [PortalPaymentController::class, 'index'])->middleware('permission:portal.payment.view')->name('payments.index');
    Route::get('payments/{id}', [PortalPaymentController::class, 'show'])->whereUuid('id')->middleware('permission:portal.payment.view')->name('payments.show');
    Route::get('payments/{id}/proof', [PortalPaymentController::class, 'proof'])->whereUuid('id')->middleware('permission:portal.payment.view')->name('payments.proof');
});

// Webhook público de Mercado Pago: sin sesión, firma x-signature obligatoria.
// Respuesta de SUNAT avisada por el SaaS de facturación propio (firma HMAC por cuenta).
Route::post('webhooks/einvoice', EInvoiceWebhookController::class)->middleware('throttle:einvoice-webhooks')->name('webhooks.einvoice');
Route::post('webhooks/mercadopago', MercadoPagoWebhookController::class)->middleware('throttle:card-webhooks')->name('webhooks.mercadopago');
