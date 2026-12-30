<?php

declare(strict_types=1);

use App\Modules\WebConnector\Http\Controllers\LegalDocumentController;
use App\Modules\WebConnector\Http\Controllers\MySiteCodeBlockController;
use App\Modules\WebConnector\Http\Controllers\MySiteController;
use App\Modules\WebConnector\Http\Controllers\Portal\PortalLegalController;
use App\Modules\WebConnector\Http\Controllers\PublicCheckoutController;
use App\Modules\WebConnector\Http\Controllers\SiteTemplateController;
use App\Modules\WebConnector\Http\Controllers\SiteTemplateInstallController;
use App\Modules\WebConnector\Http\Controllers\WebFormController;
use App\Modules\WebConnector\Http\Controllers\WebFormSubmissionController;
use App\Modules\WebConnector\Http\Controllers\WpCacheInvalidationController;
use App\Modules\WebConnector\Http\Controllers\WpComplaintController;
use App\Modules\WebConnector\Http\Controllers\WpDomainAvailabilityController;
use App\Modules\WebConnector\Http\Controllers\WpFormSubmissionController;
use App\Modules\WebConnector\Http\Controllers\WpPrivacyRequestController;
use App\Modules\WebConnector\Http\Controllers\WpPublicController;
use App\Modules\WebConnector\Http\Controllers\WpSiteController;
use App\Modules\WebConnector\Http\Controllers\WpSiteTokenController;
use App\Modules\WebConnector\Http\Controllers\PortalStoreController;
use App\Modules\WebConnector\Http\Controllers\StorePublishController;
use App\Modules\WebConnector\Services\OnlineSalesReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Rutas del módulo WebConnector (M-WCN), cargadas por WebConnectorServiceProvider
| bajo /api/v1 con el grupo `api` (nombres api.v1.*).
*/

Route::prefix('admin/web-connector')->name('admin.web-connector.')->middleware(['hub.auth', 'user.type:staff'])->group(function (): void {
    Route::get('sites', [WpSiteController::class, 'index'])->middleware(['permission:web_connector.site.view', 'feature:wordpress_connector'])->name('sites.index');
    Route::post('sites', [WpSiteController::class, 'store'])->middleware(['permission:web_connector.site.create', 'feature:wordpress_connector', 'idempotency:optional'])->name('sites.store');

    Route::prefix('sites/{id}')->whereUuid('id')->name('sites.')->middleware('feature:wordpress_connector')->group(function (): void {
        Route::get('/', [WpSiteController::class, 'show'])->middleware('permission:web_connector.site.view')->name('show');
        Route::patch('/', [WpSiteController::class, 'update'])->middleware('permission:web_connector.site.update')->name('update');
        Route::delete('/', [WpSiteController::class, 'destroy'])->middleware('permission:web_connector.site.delete')->name('destroy');
        Route::post('webhook-secret', [WpSiteController::class, 'rotateSecret'])->middleware(['permission:web_connector.site.update', 'mfa.recent'])->name('webhook-secret');
        Route::post('test-webhook', [WpSiteController::class, 'testWebhook'])->middleware('permission:web_connector.site.update')->name('test-webhook');
        Route::post('activate', [WpSiteController::class, 'activate'])->middleware(['permission:web_connector.site.update', 'idempotency:optional'])->name('activate');
        Route::post('disable', [WpSiteController::class, 'disable'])->middleware(['permission:web_connector.site.update', 'idempotency:optional'])->name('disable');

        Route::get('tokens', [WpSiteTokenController::class, 'index'])->middleware('permission:web_connector.site_token.view')->name('tokens.index');
        Route::post('tokens', [WpSiteTokenController::class, 'store'])->middleware('permission:web_connector.site_token.create')->name('tokens.store');
        Route::delete('tokens/{tokenId}', [WpSiteTokenController::class, 'destroy'])->whereUuid('tokenId')->middleware('permission:web_connector.site_token.delete')->name('tokens.destroy');
    });

    Route::get('cache-invalidations', [WpCacheInvalidationController::class, 'index'])->middleware('permission:web_connector.cache_invalidation.view')->name('cache-invalidations.index');
    Route::post('cache-invalidations', [WpCacheInvalidationController::class, 'store'])->middleware(['permission:web_connector.cache_invalidation.create', 'idempotency:optional'])->name('cache-invalidations.store');
    // Bandeja «Solicitudes web»: envíos de contacto y cotización recibidos por el plugin.
    Route::get('form-submissions', [WebFormSubmissionController::class, 'index'])->middleware('permission:web_connector.form_submission.view')->name('form-submissions.index');
    Route::get('form-submissions/summary', [WebFormSubmissionController::class, 'summary'])->middleware('permission:web_connector.form_submission.view')->name('form-submissions.summary');
    Route::get('form-submissions/{id}', [WebFormSubmissionController::class, 'show'])->whereUuid('id')->middleware('permission:web_connector.form_submission.view')->name('form-submissions.show');
    Route::patch('form-submissions/{id}', [WebFormSubmissionController::class, 'update'])->whereUuid('id')->middleware('permission:web_connector.form_submission.update')->name('form-submissions.update');

    Route::post('cache-invalidations/{id}/retry', [WpCacheInvalidationController::class, 'retry'])->whereUuid('id')->middleware(['permission:web_connector.cache_invalidation.create', 'idempotency:optional'])->name('cache-invalidations.retry');

    // Definición de formularios embebibles (y sus campos).
    Route::get('forms', [WebFormController::class, 'index'])->middleware('permission:web_connector.form.view')->name('forms.index');
    Route::post('forms', [WebFormController::class, 'store'])->middleware(['permission:web_connector.form.create', 'idempotency:optional'])->name('forms.store');
    Route::get('forms/{id}', [WebFormController::class, 'show'])->whereUuid('id')->middleware('permission:web_connector.form.view')->name('forms.show');
    Route::patch('forms/{id}', [WebFormController::class, 'update'])->whereUuid('id')->middleware('permission:web_connector.form.update')->name('forms.update');
    Route::delete('forms/{id}', [WebFormController::class, 'destroy'])->whereUuid('id')->middleware('permission:web_connector.form.delete')->name('forms.destroy');

    // Documentos legales por marca y su flujo de versiones (borrador → publicada → reemplazada).
    Route::get('legal-documents', [LegalDocumentController::class, 'index'])->middleware('permission:web_connector.legal_document.view')->name('legal-documents.index');
    Route::post('legal-documents', [LegalDocumentController::class, 'store'])->middleware(['permission:web_connector.legal_document.create', 'idempotency:optional'])->name('legal-documents.store');
    // Crear términos / privacidad / reembolsos desde plantilla editable (historia 557).
    Route::post('legal-documents/from-template', [LegalDocumentController::class, 'storeFromTemplate'])->middleware(['permission:web_connector.legal_document.create', 'idempotency:optional'])->name('legal-documents.from-template');
    Route::prefix('legal-documents/{id}')->whereUuid('id')->name('legal-documents.')->group(function (): void {
        Route::get('/', [LegalDocumentController::class, 'show'])->middleware('permission:web_connector.legal_document.view')->name('show');
        Route::patch('/', [LegalDocumentController::class, 'update'])->middleware('permission:web_connector.legal_document.update')->name('update');
        Route::delete('/', [LegalDocumentController::class, 'destroy'])->middleware('permission:web_connector.legal_document.delete')->name('destroy');
        Route::post('versions', [LegalDocumentController::class, 'storeVersion'])->middleware(['permission:web_connector.legal_document.create', 'idempotency:optional'])->name('versions.store');
        Route::patch('versions/{vid}', [LegalDocumentController::class, 'updateVersion'])->whereUuid('vid')->middleware('permission:web_connector.legal_document.update')->name('versions.update');
        Route::delete('versions/{vid}', [LegalDocumentController::class, 'destroyVersion'])->whereUuid('vid')->middleware('permission:web_connector.legal_document.delete')->name('versions.destroy');
        Route::post('versions/{vid}/publish', [LegalDocumentController::class, 'publishVersion'])->whereUuid('vid')->middleware('permission:web_connector.legal_document.approve')->name('versions.publish');
    });

    // Plantillas de sitio WordPress por segmento (M-WCN §15): biblioteca, versiones e instalaciones.
    Route::get('site-templates', [SiteTemplateController::class, 'index'])->middleware('permission:web_connector.site_template.view')->name('site-templates.index');
    Route::post('site-templates', [SiteTemplateController::class, 'store'])->middleware(['permission:web_connector.site_template.create', 'idempotency:optional'])->name('site-templates.store');
    Route::prefix('site-templates/{id}')->whereUuid('id')->name('site-templates.')->group(function (): void {
        Route::get('/', [SiteTemplateController::class, 'show'])->middleware('permission:web_connector.site_template.view')->name('show');
        Route::patch('/', [SiteTemplateController::class, 'update'])->middleware('permission:web_connector.site_template.update')->name('update');
        Route::delete('/', [SiteTemplateController::class, 'destroy'])->middleware('permission:web_connector.site_template.update')->name('destroy');
        Route::post('versions', [SiteTemplateController::class, 'storeVersion'])->middleware(['permission:web_connector.site_template_version.create', 'idempotency:optional'])->name('versions.store');
        Route::patch('versions/{vid}', [SiteTemplateController::class, 'updateVersion'])->whereUuid('vid')->middleware('permission:web_connector.site_template_version.create')->name('versions.update');
        Route::delete('versions/{vid}', [SiteTemplateController::class, 'destroyVersion'])->whereUuid('vid')->middleware('permission:web_connector.site_template_version.create')->name('versions.destroy');
        Route::post('versions/{vid}/publish', [SiteTemplateController::class, 'publishVersion'])->whereUuid('vid')->middleware('permission:web_connector.site_template_version.approve')->name('versions.publish');
    });

    Route::get('site-template-installs', [SiteTemplateInstallController::class, 'index'])->middleware('permission:web_connector.site_template_install.view')->name('site-template-installs.index');
    Route::post('site-template-installs', [SiteTemplateInstallController::class, 'store'])->middleware(['permission:web_connector.site_template_install.create', 'idempotency:optional'])->name('site-template-installs.store');
    Route::get('site-template-installs/{id}', [SiteTemplateInstallController::class, 'show'])->whereUuid('id')->middleware('permission:web_connector.site_template_install.view')->name('site-template-installs.show');
    Route::patch('site-template-installs/{id}', [SiteTemplateInstallController::class, 'update'])->whereUuid('id')->middleware('permission:web_connector.site_template_install.update')->name('site-template-installs.update');
    Route::post('site-template-installs/{id}/publish', [SiteTemplateInstallController::class, 'publish'])->whereUuid('id')->middleware(['permission:web_connector.site_template_install.approve', 'idempotency:optional'])->name('site-template-installs.publish');

    // «Mi sitio»: autoservicio del inquilino sobre su propio sitio comercial (fase 2).
    // La instalación se resuelve por la organización de la sesión (sin id en la URL).
    Route::get('my-site', [MySiteController::class, 'show'])->middleware(['permission:web_connector.my_site.view', 'feature:site_templates'])->name('my-site.show');
    Route::get('my-site/templates', [MySiteController::class, 'templates'])->middleware(['permission:web_connector.my_site.view', 'feature:site_templates'])->name('my-site.templates');
    Route::put('my-site/template', [MySiteController::class, 'chooseTemplate'])->middleware(['permission:web_connector.my_site.update', 'feature:site_templates'])->name('my-site.template');
    // Qué falta para vender en línea; sirve igual con la plantilla o con una web a medida.
    Route::get('online-sales/readiness', fn (OnlineSalesReadiness $readiness) => response()->json(['data' => $readiness->check()]))->middleware('permission:settings.setting.view')->name('online-sales.readiness');
    // Publicar la tienda en un paso (historia 558): estado, publicar y despublicar.
    Route::get('online-sales/store', [StorePublishController::class, 'show'])->middleware('permission:settings.setting.view')->name('online-sales.store');
    Route::post('online-sales/store/publish', [StorePublishController::class, 'publish'])->middleware(['permission:settings.setting.update', 'idempotency:optional'])->name('online-sales.store.publish');
    Route::post('online-sales/store/unpublish', [StorePublishController::class, 'unpublish'])->middleware(['permission:settings.setting.update', 'idempotency:optional'])->name('online-sales.store.unpublish');
    Route::put('my-site/content', [MySiteController::class, 'saveContent'])->middleware(['permission:web_connector.my_site.update', 'feature:site_templates'])->name('my-site.content');
    Route::post('my-site/images', [MySiteController::class, 'uploadImage'])->middleware(['permission:web_connector.my_site.update', 'feature:site_templates', 'throttle:30,1,my-site-images'])->name('my-site.images');
    Route::post('my-site/publish', [MySiteController::class, 'publish'])->middleware(['permission:web_connector.my_site.update', 'feature:site_templates', 'idempotency:optional'])->name('my-site.publish');

    // Bloques de código del sitio del inquilino (analítica, píxel, chat, CSS). Se inyectan
    // solo en el sitio público publicado, nunca en el portal/carrito/panel.
    Route::get('my-site/code-blocks', [MySiteCodeBlockController::class, 'index'])->middleware(['permission:web_connector.site_code_block.view', 'feature:site_templates'])->name('my-site.code-blocks.index');
    Route::post('my-site/code-blocks', [MySiteCodeBlockController::class, 'store'])->middleware(['permission:web_connector.site_code_block.create', 'feature:site_templates', 'idempotency:optional'])->name('my-site.code-blocks.store');
    Route::patch('my-site/code-blocks/{id}', [MySiteCodeBlockController::class, 'update'])->whereUuid('id')->middleware(['permission:web_connector.site_code_block.update', 'feature:site_templates'])->name('my-site.code-blocks.update');
    Route::delete('my-site/code-blocks/{id}', [MySiteCodeBlockController::class, 'destroy'])->whereUuid('id')->middleware(['permission:web_connector.site_code_block.delete', 'feature:site_templates'])->name('my-site.code-blocks.destroy');
});

// API de lectura del plugin: primero el token del sitio (fija marca y organización), luego el límite por token.
Route::prefix('public/wp')->name('public.wp.')->middleware(['wp.site', 'throttle:wp-plugin'])->group(function (): void {
    Route::get('site', [WpPublicController::class, 'site'])->name('site');
    Route::get('catalog/categories', [WpPublicController::class, 'categories'])->name('catalog.categories');
    Route::get('catalog/plans', [WpPublicController::class, 'plans'])->name('catalog.plans');
    Route::get('catalog/plans/{id}', [WpPublicController::class, 'plan'])->whereUuid('id')->name('catalog.plans.show');
    Route::get('catalog/servers', [WpPublicController::class, 'servers'])->name('catalog.servers');
    Route::get('catalog/bundles/{id}', [WpPublicController::class, 'bundle'])->where('id', '[A-Za-z0-9][A-Za-z0-9_-]{0,80}')->name('catalog.bundles.show');
    Route::get('status', [WpPublicController::class, 'status'])->name('status');
    Route::get('catalog/promotions', [WpPublicController::class, 'promotions'])->name('catalog.promotions');
    Route::get('contact', [WpPublicController::class, 'contact'])->name('contact');
    Route::get('catalog/compare', [WpPublicController::class, 'compare'])->name('catalog.compare');
    Route::get('catalog/domain-prices', [WpPublicController::class, 'domainPrices'])->name('catalog.domain-prices');
    // Disponibilidad con RDAP/WHOIS públicos (D-35); límite por IP del visitante en el controlador.
    Route::get('domains/availability', [WpDomainAvailabilityController::class, 'show'])->name('domains.availability');
    Route::get('legal-documents/{slug}', [WpPublicController::class, 'legalDocument'])->where('slug', '[a-z0-9]+([_-][a-z0-9]+)*')->name('legal-documents.show');
    Route::get('forms/{code}', [WpPublicController::class, 'form'])->where('code', '[a-z0-9]+(-[a-z0-9]+)*')->name('forms.show');
    // Envío en modo reenvío del plugin (docs/13 §9); el límite por IP del visitante va en el controlador.
    Route::post('forms/{code}/submissions', [WpFormSubmissionController::class, 'store'])->where('code', '[a-z0-9]+(-[a-z0-9]+)*')->name('forms.submissions.store');
    // Libro de Reclamaciones público: registrar una hoja y consultar su estado por el código de la constancia.
    Route::post('complaints', [WpComplaintController::class, 'store'])->name('complaints.store');
    Route::get('complaints/{code}', [WpComplaintController::class, 'status'])->where('code', '[A-Za-z0-9][A-Za-z0-9_-]{0,80}')->name('complaints.status');
    // Datos personales (ARCO, Ley 29733) públicos: presentar una solicitud y consultar su estado por el código.
    Route::post('privacy-requests', [WpPrivacyRequestController::class, 'store'])->name('privacy-requests.store');
    Route::get('privacy-requests/{code}', [WpPrivacyRequestController::class, 'status'])->where('code', '[A-Za-z0-9][A-Za-z0-9_-]{0,80}')->name('privacy-requests.status');
    // Checkout de autoservicio: crea cliente + factura y arranca el pago con Mercado Pago (relay server-side del plugin).
    Route::post('checkout', [PublicCheckoutController::class, 'store'])->name('checkout.store');
    Route::get('checkout/options', [PublicCheckoutController::class, 'options'])->name('checkout.options');
    // Compra de un dominio: cotización con IGV y pago; al pagarse se registra solo.
    Route::get('checkout/domain', [PublicCheckoutController::class, 'domainQuote'])->name('checkout.domain.quote');
    Route::post('checkout/domain', [PublicCheckoutController::class, 'domain'])->name('checkout.domain');
    Route::get('checkout/addons', [PublicCheckoutController::class, 'addons'])->name('checkout.addons');
    Route::get('checkout/vps-options', [PublicCheckoutController::class, 'vpsOptions'])->name('checkout.vps-options');
    // Previsualiza el descuento de un cupón para el total mostrado (sin crear ni cobrar nada).
    Route::post('checkout/coupon', [PublicCheckoutController::class, 'coupon'])->name('checkout.coupon');
    // Preflight CORS del widget embebible (docs/15 §4): refleja el origen solicitado.
    // La pertenencia a allowed_origins se exige en la petición real (403 origin_not_allowed).
    Route::options('{any}', function (Request $request) {
        $response = response()->noContent();
        $origin = trim((string) $request->header('Origin', ''));
        if ($origin !== '') {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Vary', 'Origin');
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST');
            $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type');
        }

        return $response;
    })->where('any', '.*')->name('preflight');
});

// Portal del cliente: documentos legales vigentes de su marca y su aceptación.
Route::prefix('portal')->name('portal.')->middleware(['hub.auth', 'user.type:customer'])->group(function (): void {
    Route::get('legal-documents', [PortalLegalController::class, 'index'])->middleware('permission:portal.legal_document.view')->name('legal-documents.index');
    Route::post('legal-acceptances', [PortalLegalController::class, 'accept'])->middleware(['permission:portal.legal_acceptance.create', 'idempotency:optional'])->name('legal-acceptances.store');
    // Tienda del área del cliente: contratar planes, registrar dominios y traer los que tiene en otra empresa.
    Route::middleware('permission:portal.order.create')->group(function (): void {
        Route::get('store', [PortalStoreController::class, 'index'])->name('store.index');
        Route::get('store/addons', [PortalStoreController::class, 'addons'])->name('store.addons');
        Route::post('store/coupon', [PortalStoreController::class, 'coupon'])->middleware('throttle:20,1')->name('store.coupon');
        Route::post('store/plan', [PortalStoreController::class, 'plan'])->middleware(['throttle:card-start', 'idempotency'])->name('store.plan');
        Route::get('store/domain', [PortalStoreController::class, 'domainQuote'])->middleware('throttle:30,1')->name('store.domain.quote');
        Route::post('store/domain', [PortalStoreController::class, 'domain'])->middleware(['throttle:card-start', 'idempotency'])->name('store.domain');
        Route::get('store/transfer', [PortalStoreController::class, 'transferQuote'])->middleware('throttle:30,1')->name('store.transfer.quote');
        Route::post('store/transfer', [PortalStoreController::class, 'transfer'])->middleware(['permission:portal.domain_operation.create', 'throttle:card-start', 'idempotency'])->name('store.transfer');
    });
    Route::get('domain-transfers', [PortalStoreController::class, 'transfers'])->middleware('permission:portal.domain.view')->name('domain-transfers.index');
    Route::post('domain-transfers/{item}/auth-code', [PortalStoreController::class, 'authCode'])->whereUuid('item')->middleware(['permission:portal.domain_operation.create', 'throttle:20,1', 'idempotency'])->name('domain-transfers.auth-code');
});
