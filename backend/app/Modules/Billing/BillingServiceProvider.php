<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Connectors\RoutedEInvoiceConnector;
use App\Modules\Billing\Console\GenerateRenewalsCommand;
use App\Modules\Billing\Console\RunDunningCommand;
use App\Modules\Billing\Contracts\CardGatewayConnector;
use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Contracts\MilestoneInvoicer;
use App\Modules\Billing\Events\DunningNoticeDue;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\PaymentRefunded;
use App\Modules\Billing\Listeners\CancelInvoicesFromOrder;
use App\Modules\Billing\Listeners\CancelRenewalsFromService;
use App\Modules\Billing\Listeners\DraftInvoiceFromOrder;
use App\Modules\Billing\Listeners\IssueCreditNoteOnRefund;
use App\Modules\Billing\Listeners\NotifyOrgOfSale;
use App\Modules\Billing\Listeners\SendDunningNotice;
use App\Modules\Billing\Listeners\SendInvoiceIssuedNotice;
use App\Modules\Billing\Listeners\SendPaymentReceipt;
use App\Modules\Billing\Services\CardGatewayResolver;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\CollectionsService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\EInvoiceConnectorResolver;
use App\Modules\Billing\Services\EInvoiceService;
use App\Modules\Billing\Services\MilestoneInvoiceService;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Billing\Services\ProofStorage;
use App\Modules\Orders\Events\OrderApproved;
use App\Modules\Orders\Events\OrderCancelled;
use App\Modules\Services\Events\ServiceCancelled;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Billing (M-BIL, franja MVP): factura/boleta inicial al aprobar el
 * pedido, emisión con series de BRD, envío al conector electrónico (simulado
 * mientras no se elija el OSE/PSE, D-01), representación imprimible,
 * renovaciones y anulación; pagos (manuales y vouchers del portal) con
 * aplicación a comprobantes, anulación, antigüedad de deuda y avisos de cobranza.
 * Pasarela de tarjetas (D-18): Mercado Pago Checkout Pro (CardPaymentService +
 * Connectors/MercadoPagoConnector), activa solo con MP_ACCESS_TOKEN y MP_WEBHOOK_SECRET.
 */
final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(InvoiceService::class);
        $this->app->scoped(MilestoneInvoicer::class, MilestoneInvoiceService::class);
        $this->app->scoped(PaymentService::class);
        $this->app->scoped(CollectionsService::class);
        $this->app->scoped(ProofStorage::class);
        $this->app->scoped(CardPaymentService::class);
        $this->app->scoped(CardGatewayResolver::class);
        // Pasarela de tarjetas POR ORGANIZACIÓN (D-46): se resuelve la cuenta de Mercado
        // Pago de la organización EN CONTEXTO (el checkout de un inquilino usa la suya; la
        // operadora la suya o el .env). Resolver por la organización del contexto —y nunca
        // "la cuenta probada más recientemente de cualquiera"— evita que un inquilino desvíe
        // los cobros del sistema (su checkout corre en SU organización, no en la operadora).
        $this->app->bind(CardGatewayConnector::class, fn ($app): CardGatewayConnector => $app->make(CardGatewayResolver::class)
            ->forOrganization($app->make(CurrentOrganization::class)->idOrNull()));
        // Facturación electrónica POR EMPRESA EMISORA: Nubefact o el SaaS propio, según la cuenta cuyo RUC coincide.
        $this->app->scoped(EInvoiceConnectorResolver::class);
        $this->app->scoped(EInvoiceService::class);
        $this->app->bind(EInvoiceConnector::class, RoutedEInvoiceConnector::class);
    }

    public function boot(): void
    {
        Event::listen(OrderApproved::class, DraftInvoiceFromOrder::class);
        Event::listen(OrderCancelled::class, CancelInvoicesFromOrder::class);
        Event::listen(ServiceCancelled::class, CancelRenewalsFromService::class);
        // Reembolso total → nota de crédito SUNAT (motivo 06) sobre los comprobantes que saldaba.
        Event::listen(PaymentRefunded::class, IssueCreditNoteOnRefund::class);
        // Avisos por correo al cliente (M-BIL): factura emitida, pago recibido y cobranza.
        Event::listen(InvoiceIssued::class, SendInvoiceIssuedNotice::class);
        Event::listen(InvoicePaid::class, SendPaymentReceipt::class);
        // Venta de tienda/checkout pagada → aviso en la campana al personal vendedor ("¡Nueva venta!").
        Event::listen(InvoicePaid::class, NotifyOrgOfSale::class);
        Event::listen(DunningNoticeDue::class, SendDunningNotice::class);
        RateLimiter::for('einvoice-webhooks', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('card-webhooks', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('card-confirm', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Cada intento crea una preferencia en Mercado Pago con el token del comercio: se limita por usuario.
        RateLimiter::for('card-start', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        $this->loadViewsFrom(__DIR__.'/resources/views', 'billing');

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateRenewalsCommand::class, RunDunningCommand::class, \App\Modules\Billing\Console\TenantPaymentMethodsCommand::class]);
        }
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
