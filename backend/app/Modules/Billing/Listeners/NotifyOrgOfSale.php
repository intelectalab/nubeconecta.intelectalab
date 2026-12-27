<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Support\InvoiceNotificationHelper;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pago recibido de una venta de tienda/checkout (`custom.origin = 'order'`) → avisa en la
 * campana al personal de la organización VENDEDORA (permiso `orders.order.view`): "¡Nueva venta!".
 *
 * Para un revendedor (inquilino), este es el aviso de que su página vendió. No notifica
 * renovaciones, ajustes, notas ni la propia suscripción SaaS del inquilino (otros `origin`).
 * Aditivo y a prueba de fallos: cualquier error se registra y no afecta el cobro. Se ejecuta
 * tras el commit (InvoicePaid es ShouldDispatchAfterCommit), como exige UserNotifier.
 */
final class NotifyOrgOfSale
{
    /** Orígenes que son una venta nueva: pedido del panel y checkout de la web del inquilino (no renovaciones/ajustes/SaaS). */
    private const SALE_ORIGINS = ['order', 'self_service_checkout', 'domain_checkout'];

    public function __construct(private readonly CurrentOrganization $organization) {}

    public function handle(InvoicePaid $event): void
    {
        // Fija la organización de la factura (también sincroniza la GUC de RLS): la consulta
        // ve la factura de esa organización sin saltarse el aislamiento.
        $this->organization->set($event->organizationId);

        $invoice = Invoice::query()->find($event->invoiceId);
        if ($invoice === null) {
            return;
        }
        if (! in_array($invoice->custom['origin'] ?? null, self::SALE_ORIGINS, true)) {
            return;   // solo ventas nuevas (pedido de panel o checkout de la web)
        }

        $cliente = (string) (Customer::query()->where('id', $invoice->customer_id)->value('legal_name') ?? 'Cliente');
        $total = InvoiceNotificationHelper::money((int) $invoice->total_minor, (string) $invoice->currency);
        $body = trim(($invoice->fullNumber() ?? '').' · '.$cliente.' · '.$total, ' ·');

        try {
            app(UserNotifier::class)->toPermission(
                $event->organizationId,
                'orders.order.view',
                'orders.sale',
                '¡Nueva venta!',
                $body,
                '#facturas',
            );
        } catch (Throwable $e) {
            Log::warning('No se pudo notificar la nueva venta.', ['invoice_id' => $invoice->id, 'error' => $e->getMessage()]);
        }
    }
}
