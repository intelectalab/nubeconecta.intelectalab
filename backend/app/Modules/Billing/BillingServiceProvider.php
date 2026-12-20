<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Billing\Connectors\FakeEInvoiceConnector;
use App\Modules\Billing\Connectors\MercadoPagoConnector;
use App\Modules\Billing\Connectors\UnconfiguredEInvoiceConnector;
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
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\CollectionsService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\MilestoneInvoiceService;
use App\Modules\Billing\Services\PaymentService;
use App\Shared\Organization\Platform;
use Illuminate\Support\Facades\DB;
use App\Modules\Billing\Services\ProofStorage;
use App\Modules\Orders\Events\OrderApproved;
use App\Modules\Orders\Events\OrderCancelled;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Services\Events\ServiceCancelled;
use App\Modules\Vault\Services\VaultService;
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
        // Credenciales de Mercado Pago: primero la Bóveda (si el operador las cargó
        // en "Servicios externos"), con respaldo al .env para no cortar el cobro vivo.
        $this->app->bind(CardGatewayConnector::class, function ($app): CardGatewayConnector {
            // Solo la cuenta de la ORGANIZACIÓN OPERADORA: nunca la de un inquilino, para
            // que un inquilino no pueda desviar los cobros del sistema a su Mercado Pago
            // (su cuenta no debe elegirse por tener el last_tested_at más reciente).
            $account = Platform::crossOrg(function () {
                $operatorId = DB::table('organizations')->where('is_operator', true)->value('id');

                return $operatorId === null ? null : ProviderAccount::withoutGlobalScope('organization')
                    ->where('organization_id', $operatorId)
                    ->where('connector', 'mercadopago')
                    ->where('connector_enabled', true)
                    ->orderByDesc('last_tested_at')
                    ->first();
            });
            if ($account !== null) {
                $creds = $app->make(VaultService::class)->connectorCredentials('provider_account', (string) $account->id);
                if (is_array($creds) && ! empty($creds['access_token'])) {
                    return MercadoPagoConnector::withCredentials($creds);
                }
            }

            return MercadoPagoConnector::fromConfig();
        });
        $this->app->bind(EInvoiceConnector::class, function (): EInvoiceConnector {
            $driver = (string) config('hub.billing.einvoice.driver', 'fake');

            return $driver === 'fake' ? new FakeEInvoiceConnector : new UnconfiguredEInvoiceConnector($driver);
        });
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
        RateLimiter::for('card-webhooks', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('card-confirm', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        // Cada intento crea una preferencia en Mercado Pago con el token del comercio: se limita por usuario.
        RateLimiter::for('card-start', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
        $this->loadViewsFrom(__DIR__.'/resources/views', 'billing');

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateRenewalsCommand::class, RunDunningCommand::class]);
        }
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
