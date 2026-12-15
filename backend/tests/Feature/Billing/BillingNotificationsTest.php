<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Listeners\SendInvoiceIssuedNotice;
use App\Modules\Billing\Listeners\SendPaymentReceipt;
use App\Modules\Billing\Services\CollectionsService;
use Illuminate\Support\Facades\DB;

/**
 * Avisos por correo al cliente desde Billing: factura emitida, pago recibido y
 * cobranza. Se invocan los listeners directamente (los eventos son after-commit y
 * no dispararían dentro de la transacción del test).
 */
final class BillingNotificationsTest extends SalesFlowTestCase
{
    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.billing.auto_issue' => true]); // approvedOrder emite la factura al aprobar.
        $this->org = (string) DB::table('organizations')->value('id');
    }

    /** Cliente con correo + una factura emitida (1 x mensual = 1990 + 18% IGV = 2348). */
    private function emailedInvoice(string $email): object
    {
        $customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Avisos SAC', 'tax_id_type' => 'ruc',
            'tax_id' => self::ruc(random_int(100, 9999)), 'email' => $email, 'country' => 'PE',
            'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $this->approvedOrder($customer, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $invoice = DB::table('invoices')->where('customer_id', $customer)->first();
        $this->assertNotNull($invoice);

        return (object) ['customer_id' => $customer, 'invoice' => $invoice];
    }

    public function test_invoice_issued_notifies_customer(): void
    {
        // auto_issue=true → al aprobar el pedido se emite la factura y se dispara el aviso real.
        $x = $this->emailedInvoice('facturas@cliente.test');

        $d = DB::table('notification_deliveries')->where('event', 'billing.invoice_issued')->where('entity_id', $x->invoice->id)->first();
        $this->assertNotNull($d);
        $this->assertSame('facturas@cliente.test', $d->recipient_address);
        $this->assertStringContainsString('23.48', (string) $d->body_snapshot); // total con IGV
        // Un solo aviso por factura (dedupe por evento+destinatario+entidad).
        $this->assertSame(1, DB::table('notification_deliveries')->where('event', 'billing.invoice_issued')->where('entity_id', $x->invoice->id)->count());
    }

    public function test_invoice_issued_skips_self_service(): void
    {
        // Sin auto_issue la factura queda en borrador (no dispara el aviso real); la marcamos
        // self_service y al invocar el listener NO debe enviar (el checkout tiene su propio correo).
        config(['hub.billing.auto_issue' => false]);
        $x = $this->emailedInvoice('selfservice@cliente.test');
        DB::table('invoices')->where('id', $x->invoice->id)->update(['custom' => json_encode(['self_service' => true])]);
        app(SendInvoiceIssuedNotice::class)->handle(new InvoiceIssued($this->org, $x->invoice->id, $x->customer_id));

        $this->assertSame(0, DB::table('notification_deliveries')->where('event', 'billing.invoice_issued')->where('entity_id', $x->invoice->id)->count());
    }

    public function test_payment_received_notifies_customer(): void
    {
        $x = $this->emailedInvoice('pagos@cliente.test');
        DB::table('invoices')->where('id', $x->invoice->id)->update(['status' => 'paid', 'balance_minor' => 0, 'paid_at' => now()]);
        app(SendPaymentReceipt::class)->handle(new InvoicePaid($this->org, $x->invoice->id, $x->customer_id));

        $d = DB::table('notification_deliveries')->where('event', 'billing.payment_received')->where('entity_id', $x->invoice->id)->first();
        $this->assertNotNull($d);
        $this->assertSame('pagos@cliente.test', $d->recipient_address);
        $this->assertStringContainsString('23.48', (string) $d->body_snapshot);
    }

    public function test_dunning_notice_is_emailed_and_marked_sent(): void
    {
        $x = $this->emailedInvoice('cobranza@cliente.test');
        // Factura vencida hace 5 días → la secuencia de cobranza registra un aviso.
        DB::table('invoices')->where('id', $x->invoice->id)->update([
            'status' => 'issued', 'balance_minor' => $x->invoice->total_minor, 'paid_at' => null,
            'due_date' => now()->subDays(5)->toDateString(),
        ]);

        // runDunning registra el aviso y dispara DunningNoticeDue (que en estos tests corre en vivo).
        $created = app(CollectionsService::class)->runDunning();
        $this->assertGreaterThan(0, $created);
        $de = DB::table('dunning_events')->where('invoice_id', $x->invoice->id)->first();
        $this->assertNotNull($de);

        // Se envió el correo de cobranza (sin contacto 'billing' → cae al correo del cliente).
        $d = DB::table('notification_deliveries')
            ->where('entity_id', $x->invoice->id)
            ->whereIn('event', ['dunning.renewal_notice', 'dunning.due_notice', 'dunning.suspension_notice'])
            ->first();
        $this->assertNotNull($d);
        $this->assertSame('cobranza@cliente.test', $d->recipient_address);

        // El evento de cobranza quedó marcado como enviado (detail.delivery).
        $after = DB::table('dunning_events')->where('id', $de->id)->first();
        $this->assertSame('sent', json_decode((string) $after->detail, true)['delivery']);
    }

    public function test_dunning_consolidates_several_invoices_of_one_customer_into_one_email(): void
    {
        // Un cliente con DOS facturas idénticas vencidas el mismo día (p. ej. un checkout
        // reenviado que generó duplicadas): la cobranza manda UN solo correo, no uno por factura.
        $customer = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Duplicado SAC', 'tax_id_type' => 'ruc',
            'tax_id' => self::ruc(random_int(100, 9999)), 'email' => 'dup@cliente.test', 'country' => 'PE',
            'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data.id');
        $this->approvedOrder($customer, [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $this->approvedOrder($customer, [['plan_id' => $this->monthly, 'quantity' => 1]]);

        $invoices = DB::table('invoices')->where('customer_id', $customer)->get();
        $this->assertCount(2, $invoices);
        $due = now()->subDays(5)->toDateString();
        foreach ($invoices as $inv) {
            DB::table('invoices')->where('id', $inv->id)->update([
                'status' => 'issued', 'balance_minor' => $inv->total_minor, 'paid_at' => null, 'due_date' => $due,
            ]);
        }

        $created = app(CollectionsService::class)->runDunning();
        $this->assertGreaterThan(0, $created);

        // Un evento de cobranza por factura…
        $this->assertGreaterThanOrEqual(2, DB::table('dunning_events')->whereIn('invoice_id', $invoices->pluck('id'))->count());
        // …pero UN solo correo de cobranza para el cliente (dedupe por cliente + etapa + día).
        $this->assertSame(1, DB::table('notification_deliveries')
            ->where('recipient_address', 'dup@cliente.test')
            ->whereIn('event', ['dunning.renewal_notice', 'dunning.due_notice', 'dunning.suspension_notice'])
            ->count());
    }
}
