<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Events\NoteIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/** Notas de crédito y débito enlazadas (RN-BIL-017): el comprobante emitido no se edita. */
final class CreditDebitNotesTest extends SalesFlowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['credit_note', 'FC01'], ['debit_note', 'FD01']] as [$type, $series]) {
            $this->postJson('/api/v1/admin/document-series', ['legal_entity_id' => $this->entity, 'document_type' => $type, 'series' => $series])->assertCreated();
        }
    }

    /** Factura emitida de 9 500 + IGV = 11 210. */
    private function issuedInvoice(): array
    {
        $order = $this->approvedOrder(items: [['plan_id' => $this->hourly]]);
        $id = DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order['id']])->value('id');

        return $this->postJson("/api/v1/admin/invoices/{$id}/issue", [], $this->key())->assertOk()->json('data');
    }

    public function test_credit_note_takes_next_series_number_leaves_invoice_content_intact_and_is_idempotent(): void
    {
        Event::fake([NoteIssued::class]);
        $invoice = $this->issuedInvoice();
        $before = DB::table('invoices')->where('id', $invoice['id'])->first();
        $itemsBefore = DB::table('invoice_items')->where('invoice_id', $invoice['id'])->orderBy('id')->get()->toArray();

        $headers = $this->key();
        $body = ['reason_code' => '05', 'reason' => 'Descuento comercial', 'items' => [['description' => 'Descuento', 'unit_price_minor' => 1000]]];
        $note = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", $body, $headers)->assertCreated()->json('data');
        $this->assertSame(['credit_note', 'FC01-00000001', 'issued', 'pending', 1180, 0, $invoice['id']],
            [$note['type'], $note['number'], $note['status'], $note['fiscal_status'], $note['total_minor'], $note['balance_minor'], $note['references_invoice_id']]);

        // Misma clave: misma respuesta y un solo número consumido.
        $again = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", $body, $headers)->assertCreated()->json('data');
        $this->assertSame($note['id'], $again['id']);
        $this->assertSame(1, DB::table('invoices')->where('type', 'credit_note')->count());
        $this->assertSame(2, (int) DB::table('document_series')->where('series', 'FC01')->value('next_number'));

        // El siguiente número de la serie es el 2.
        $second = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", ['reason_code' => '05', 'reason' => 'Otro descuento', 'items' => [['description' => 'Descuento', 'unit_price_minor' => 500]]], $this->key())->assertCreated()->json('data');
        $this->assertSame('FC01-00000002', $second['number']);

        // La factura conserva número, líneas y total; solo baja su saldo.
        $after = DB::table('invoices')->where('id', $invoice['id'])->first();
        foreach (['series', 'number', 'subtotal_minor', 'tax_minor', 'total_minor', 'issue_date', 'type'] as $col) {
            $this->assertSame($before->$col, $after->$col, $col);
        }
        // assertEquals (no assertSame): son filas recién leídas, instancias stdClass distintas; se comparan por valor.
        $this->assertEquals($itemsBefore, DB::table('invoice_items')->where('invoice_id', $invoice['id'])->orderBy('id')->get()->toArray());
        $this->assertSame(11210 - 1180 - 590, (int) $after->balance_minor);
        $this->assertSame('issued', $after->status);

        // Auditoría y evento.
        $this->assertTrue(DB::table('audit_events')->where('entity_id', $note['id'])->where('action', 'invoice.credit_note_issued')->exists());
        Event::assertDispatched(NoteIssued::class, fn (NoteIssued $e) => $e->noteId === $note['id'] && $e->type === 'credit_note' && $e->originalInvoiceId === $invoice['id']);
    }

    public function test_total_credit_without_payments_voids_the_invoice_copying_its_lines(): void
    {
        $invoice = $this->issuedInvoice();
        $note = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", ['reason_code' => '01', 'reason' => 'Anulación de la operación'], $this->key())->assertCreated()->json('data');
        $this->assertSame($invoice['total_minor'], $note['total_minor']);
        $this->assertCount(count($invoice['items']), $note['items']);

        $row = DB::table('invoices')->where('id', $invoice['id'])->first(['status', 'balance_minor', 'voided_at', 'total_minor']);
        $this->assertSame(['void', 0, $invoice['total_minor']], [$row->status, (int) $row->balance_minor, (int) $row->total_minor]);
        $this->assertNotNull($row->voided_at);

        // Sobre un comprobante anulado ya no caben notas.
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", ['reason_code' => '05', 'reason' => 'x otra', 'items' => [['description' => 'd', 'unit_price_minor' => 100]]], $this->key()), 409, 'invalid_transition');
    }

    public function test_credit_cannot_exceed_creditable_amount_and_total_reasons_require_full_total(): void
    {
        $invoice = $this->issuedInvoice();
        $url = "/api/v1/admin/invoices/{$invoice['id']}/credit-notes";
        $this->assertProblem($this->postJson($url, ['reason_code' => '09', 'reason' => 'Demasiado', 'items' => [['description' => 'Ajuste', 'unit_price_minor' => 9501]]], $this->key()), 422, 'note_exceeds_balance');
        $this->assertProblem($this->postJson($url, ['reason_code' => '06', 'reason' => 'Devolución', 'items' => [['description' => 'Parcial', 'unit_price_minor' => 1000]]], $this->key()), 422, 'note_reason_requires_total');
        $this->postJson($url, ['reason_code' => '99', 'reason' => 'Inválido', 'items' => [['description' => 'x', 'unit_price_minor' => 100]]], $this->key())->assertStatus(422);
        $this->assertSame(0, DB::table('invoices')->where('type', 'credit_note')->count());
        $this->assertSame(1, (int) DB::table('document_series')->where('series', 'FC01')->value('next_number'));
    }

    public function test_debit_note_is_a_collectable_document_with_its_own_balance(): void
    {
        $invoice = $this->issuedInvoice();
        $note = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/debit-notes", ['reason_code' => '01', 'reason' => 'Intereses por mora', 'items' => [['description' => 'Mora', 'unit_price_minor' => 2000]]], $this->key())->assertCreated()->json('data');
        $this->assertSame(['debit_note', 'FD01-00000001', 2360, 2360], [$note['type'], $note['number'], $note['total_minor'], $note['balance_minor']]);
        $this->assertSame($invoice['balance_minor'], (int) DB::table('invoices')->where('id', $invoice['id'])->value('balance_minor'));
    }

    public function test_note_on_non_issued_invoice_is_rejected(): void
    {
        $order = $this->approvedOrder(items: [['plan_id' => $this->hourly]]);
        $draftId = DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order['id']])->value('id'); // borrador
        $body = ['reason_code' => '05', 'reason' => 'Descuento', 'items' => [['description' => 'd', 'unit_price_minor' => 100]]];
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$draftId}/credit-notes", $body, $this->key()), 409, 'invalid_transition');
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$draftId}/debit-notes", ['reason_code' => '02'] + $body, $this->key()), 409, 'invalid_transition');
        $this->assertSame(0, DB::table('invoices')->whereIn('type', ['credit_note', 'debit_note'])->count());
    }

    public function test_requires_invoice_create_permission(): void
    {
        $invoice = $this->issuedInvoice();
        $org = (string) DB::table('organizations')->value('id');
        $role = Role::create(['organization_id' => $org, 'code' => 'solo-lectura-fact', 'name' => 'Solo lectura', 'audience' => 'staff', 'is_system' => false]);
        $role->syncPermissionIds([(string) Permission::query()->where('code', 'billing.invoice.view')->value('id')]);
        $this->actAs($this->makeUser(['solo-lectura-fact'], mfa: true));

        $body = ['reason_code' => '05', 'reason' => 'Descuento', 'items' => [['description' => 'd', 'unit_price_minor' => 100]]];
        $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", $body, $this->key())->assertForbidden();
        $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/debit-notes", ['reason_code' => '02'] + $body, $this->key())->assertForbidden();
    }

    public function test_voiding_payment_after_credit_note_excess_reverses_the_credit_balance(): void
    {
        // Factura emitida (11 210) cobrada por completo (pago validado) → factura pagada.
        $invoice = $this->issuedInvoice();
        $customerId = (string) DB::table('invoices')->where('id', $invoice['id'])->value('customer_id');
        $bankMethod = PaymentMethod::query()->where('code', 'bank_transfer')->value('id');
        $payment = $this->postJson('/api/v1/admin/payments', [
            'customer_id' => $customerId, 'payment_method_id' => $bankMethod, 'amount_minor' => $invoice['total_minor'], 'currency' => 'PEN',
            'received_at' => now()->toDateString(), 'validate' => true, 'allocations' => [['invoice_id' => $invoice['id'], 'amount_minor' => $invoice['total_minor']]],
        ], $this->key())->assertCreated()->json('data');
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice['id'])->value('status'));

        // Nota de crédito sobre la factura YA pagada: su importe (1 180) se vuelve saldo a favor.
        $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/credit-notes", ['reason_code' => '05', 'reason' => 'Descuento comercial', 'items' => [['description' => 'Descuento', 'unit_price_minor' => 1000]]], $this->key())->assertCreated();
        $net = fn (): int => (int) DB::table('credit_balances')->where('customer_id', $customerId)->where('source_type', 'credit_note')
            ->selectRaw("coalesce(sum(case when direction = 'credit' then amount_minor else -amount_minor end), 0) as n")->value('n');
        $this->assertSame(1180, $net());

        // Se anula el pago (registro erróneo): la factura recupera saldo y el saldo a favor que
        // sostenía ese pago se revierte; el cliente no conserva el dinero devuelto Y el saldo (D5).
        $this->postJson("/api/v1/admin/payments/{$payment['id']}/void", ['reason' => 'Pago registrado por error'], $this->key())->assertOk();

        $this->assertSame(0, $net());
        $this->assertTrue(DB::table('credit_balances')->where('customer_id', $customerId)->where('direction', 'debit')->where('source_type', 'credit_note')->exists());
        $this->assertTrue(DB::table('audit_events')->where('action', 'credit_balance.reversed')->where('entity_id', $invoice['id'])->exists());

        // La factura dejó de estar pagada: recupera saldo (total − nota de crédito vigente).
        $inv = DB::table('invoices')->where('id', $invoice['id'])->first(['status', 'balance_minor']);
        $this->assertSame($invoice['total_minor'] - 1180, (int) $inv->balance_minor);
        $this->assertNotSame('paid', $inv->status);
    }

    public function test_notes_are_isolated_by_organization(): void
    {
        $invoice = $this->issuedInvoice();
        $note = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/debit-notes", ['reason_code' => '02', 'reason' => 'Aumento', 'items' => [['description' => 'd', 'unit_price_minor' => 100]]], $this->key())->assertCreated()->json('data');

        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra organización facturación', 'slug' => 'otra-notas']);
        app(CurrentOrganization::class)->set($other);
        $this->assertNull(Invoice::query()->find($note['id']));
        $this->assertNull(Invoice::query()->find($invoice['id']));
    }
}
