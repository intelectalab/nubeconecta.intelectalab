<?php

declare(strict_types=1);

namespace App\Modules\Services;

use App\Modules\Inventory\Connectors\ContaboConnector;
use App\Modules\Inventory\Connectors\UnconfiguredContaboConnector;
use App\Modules\Inventory\Connectors\UnconfiguredWhmConnector;
use App\Modules\Inventory\Connectors\WhmConnector;
use App\Modules\Inventory\Contracts\VpsGateway;
use App\Modules\Inventory\Contracts\WhmGateway;
use App\Modules\Orders\Events\OrderApproved;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Contracts\ServiceProvisioner;
use App\Modules\Services\Support\VaultConnectorGateways;
use App\Modules\Billing\Events\InvoiceDiscarded;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Orders\Events\OrderCancelled;
use App\Modules\Services\Events\ServiceActivated;
use App\Modules\Services\Events\ServiceCancelled;
use App\Modules\Services\Events\ServiceReactivated;
use App\Modules\Services\Events\ServiceSuspended;
use App\Modules\Services\Listeners\AdvanceCommercialDueDate;
use App\Modules\Services\Listeners\ApplyPaidPlanChange;
use App\Modules\Services\Listeners\CancelUnpaidPlanChange;
use App\Modules\Services\Listeners\CancelPendingServicesFromOrder;
use App\Modules\Services\Listeners\CreateServicesFromOrder;
use App\Modules\Services\Listeners\QueueProviderSync;
use App\Modules\Services\Listeners\ReactivateServicesOnPayment;
use App\Modules\Services\Listeners\SendServiceStatusNotice;
use App\Modules\Services\Services\ServiceLifecycle;
use App\Modules\Services\Support\HostingAwareProvisioner;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Services (M-SRV, franja MVP): servicios creados al aprobar un pedido,
 * activación con aprovisionamiento manual y suscripción, suspensión,
 * reactivación y cancelación; listado/ficha en el panel y en el portal.
 */
final class ServicesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(WhmGateway::class, function (): WhmGateway {
            $connector = WhmConnector::fromConfig();

            return $connector->isConfigured() ? $connector : new UnconfiguredWhmConnector;
        });
        $this->app->bind(VpsGateway::class, function (): VpsGateway {
            $connector = ContaboConnector::fromConfig();

            return $connector->isConfigured() ? $connector : new UnconfiguredContaboConnector;
        });
        // Gateways de hosting/VPS POR ORGANIZACIÓN (credenciales de la Bóveda de la cuenta
        // de la org; nunca globales). El aprovisionamiento cae a manual si la org no tiene cuenta.
        $this->app->bind(OrgConnectorGateways::class, VaultConnectorGateways::class);
        // Driver 'manual' (por defecto) o servicio no-hosting: ManualProvisioner; 'whm' + hosting: WhmProvisioner.
        $this->app->bind(ServiceProvisioner::class, HostingAwareProvisioner::class);
        $this->app->scoped(ServiceLifecycle::class);
    }

    public function boot(): void
    {
        // Se registra antes que Billing (bootstrap/providers.php): la factura inicial enlaza los servicios.
        Event::listen(OrderApproved::class, CreateServicesFromOrder::class);
        Event::listen(OrderCancelled::class, CancelPendingServicesFromOrder::class);
        Event::listen(InvoicePaid::class, AdvanceCommercialDueDate::class);
        // Pago de lo vencido → reactiva lo que suspendió la cobranza (RN-SRV-006).
        Event::listen(InvoicePaid::class, ReactivateServicesOnPayment::class);
        // Cambio de plan pedido por el cliente: se aplica al pagarse y se cierra si nadie paga (RN-SRV-031).
        Event::listen(InvoicePaid::class, ApplyPaidPlanChange::class);
        Event::listen(InvoiceDiscarded::class, CancelUnpaidPlanChange::class);
        // Suspender, reactivar o cancelar llega al proveedor, o crea una tarea (RN-SRV-005).
        Event::listen(ServiceSuspended::class, QueueProviderSync::class);
        Event::listen(ServiceReactivated::class, QueueProviderSync::class);
        Event::listen(ServiceCancelled::class, QueueProviderSync::class);
        // Avisos por correo al cliente sobre el estado de su servicio.
        Event::listen(ServiceActivated::class, SendServiceStatusNotice::class);
        Event::listen(ServiceSuspended::class, SendServiceStatusNotice::class);
        Event::listen(ServiceReactivated::class, SendServiceStatusNotice::class);
        Event::listen(ServiceCancelled::class, SendServiceStatusNotice::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(__DIR__.'/routes/api.php');
        }
    }
}
