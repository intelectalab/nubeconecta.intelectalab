<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Listeners\NotifyOrgOfSale;
use Illuminate\Support\Facades\DB;

/**
 * Aviso "¡Nueva venta!" en la campana del personal vendedor cuando se paga una venta
 * (pedido del panel o checkout de la web del inquilino). No dispara en renovaciones/ajustes.
 */
final class SaleNotificationTest extends SalesFlowTestCase
{
    /** La factura de venta del cliente RUC con el origen indicado (la crea approvedOrder con 'order'). */
    private function saleInvoice(): object
    {
        $this->approvedOrder();   // la aprobación emite la factura del pedido (custom.origin='order')
        $invoice = DB::table('invoices')->where('customer_id', $this->rucCustomer)
            ->whereRaw("custom->>'origin' = 'order'")->orderByDesc('created_at')->first();
        $this->assertNotNull($invoice, 'la aprobación del pedido debió emitir una factura origin=order');

        return $invoice;
    }

    public function test_paid_order_sale_notifies_seller_staff_in_the_bell(): void
    {
        $this->actAs($this->admin);
        $invoice = $this->saleInvoice();
        $org = (string) $this->admin->organization_id;

        app(NotifyOrgOfSale::class)->handle(new InvoicePaid($org, $invoice->id, $this->rucCustomer));

        $this->assertDatabaseHas('user_notifications', [
            'organization_id' => $org, 'user_id' => $this->admin->id, 'type' => 'orders.sale',
        ]);
    }

    public function test_self_service_checkout_sale_also_notifies(): void
    {
        $this->actAs($this->admin);
        $invoice = $this->saleInvoice();
        $org = (string) $this->admin->organization_id;

        // Simula el origen de la venta de la web del inquilino.
        DB::table('invoices')->where('id', $invoice->id)
            ->update(['custom' => DB::raw("jsonb_set(custom, '{origin}', '\"self_service_checkout\"')")]);

        app(NotifyOrgOfSale::class)->handle(new InvoicePaid($org, $invoice->id, $this->rucCustomer));

        $this->assertDatabaseHas('user_notifications', [
            'organization_id' => $org, 'user_id' => $this->admin->id, 'type' => 'orders.sale',
        ]);
    }

    public function test_non_sale_invoice_does_not_notify(): void
    {
        $this->actAs($this->admin);
        $invoice = $this->saleInvoice();
        $org = (string) $this->admin->organization_id;

        // Una renovación NO es venta nueva: no debe avisar.
        DB::table('invoices')->where('id', $invoice->id)
            ->update(['custom' => DB::raw("jsonb_set(custom, '{origin}', '\"renewal\"')")]);

        app(NotifyOrgOfSale::class)->handle(new InvoicePaid($org, $invoice->id, $this->rucCustomer));

        $this->assertDatabaseMissing('user_notifications', [
            'organization_id' => $org, 'user_id' => $this->admin->id, 'type' => 'orders.sale',
        ]);
    }
}
