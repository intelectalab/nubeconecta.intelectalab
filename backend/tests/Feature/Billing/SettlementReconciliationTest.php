<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentMethod;

/**
 * Conciliación de la liquidación de la pasarela (settlement): importar el reporte
 * CSV y cuadrar los cobros con los pagos registrados.
 */
final class SettlementReconciliationTest extends SalesFlowTestCase
{
    private PaymentMethod $method;

    protected function setUp(): void
    {
        parent::setUp();
        $this->method = PaymentMethod::query()->where('code', 'card_gateway')->firstOrFail();
    }

    private function payment(string $externalId, int $amountMinor): void
    {
        $this->paymentWith($externalId, $amountMinor, 'PEN', 'reported');
    }

    /** @param array<string,mixed> $extra */
    private function paymentWith(string $externalId, int $amountMinor, string $currency, string $status, array $extra = []): void
    {
        (new Payment)->forceFill(array_merge([
            'customer_id' => $this->rucCustomer,
            'payment_method_id' => $this->method->id,
            'status' => $status,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'fee_minor' => 0,
            'external_id' => $externalId,
            'reported_via' => 'webhook',
            'received_at' => now(),
        ], $extra))->save();
    }

    /** @return array<string,mixed> resumen de la importación */
    private function import(string $csv): array
    {
        return $this->postJson('/api/v1/admin/settlements/import', [
            'payment_method_id' => $this->method->id, 'csv' => $csv,
        ])->assertOk()->json('data');
    }

    public function test_import_matches_flags_difference_and_leaves_unmatched(): void
    {
        $this->payment('MP-1', 45000);  // cuadra exacto con 450.00
        $this->payment('MP-2', 99999);  // el pago difiere del CSV (500.00) → difference

        $csv = implode("\n", [
            'fecha,tipo,external_id,bruto,comision,moneda,referencia',
            '2026-12-10,cobro,MP-1,450.00,15.50,PEN,ABONO-1',
            '2026-12-10,cobro,MP-2,500.00,17.00,PEN,ABONO-1',
            '2026-12-10,cobro,MP-DESCONOCIDO,100.00,3.50,PEN,ABONO-1',
            '2026-12-11,reembolso,MP-REF-9,-120.00,0,PEN,ABONO-2',
        ]);

        $sum = $this->import($csv);
        $this->assertSame(4, $sum['imported']);
        $this->assertSame(1, $sum['matched']);
        $this->assertSame(1, $sum['difference']);
        $this->assertSame(2, $sum['unmatched']); // desconocido + reembolso

        // Neto recalculado = bruto − comisión (lo que impone el esquema).
        $this->assertDatabaseHas('payment_settlement_lines', [
            'external_id' => 'MP-1', 'status' => 'matched', 'gross_minor' => 45000, 'fee_minor' => 1550, 'net_minor' => 43450,
        ]);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-2', 'status' => 'difference']);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-REF-9', 'transaction_type' => 'refund', 'status' => 'unmatched']);
    }

    public function test_reimport_is_idempotent(): void
    {
        $csv = "fecha,tipo,external_id,bruto,comision,moneda\n2026-12-10,cobro,MP-X,10.00,0.50,PEN\n";
        $this->assertSame(1, $this->import($csv)['imported']);

        $second = $this->import($csv);
        $this->assertSame(0, $second['imported']);
        $this->assertSame(1, $second['duplicated']);
    }

    public function test_summary_totals_gross_fee_and_net(): void
    {
        $csv = "fecha,tipo,external_id,bruto,comision,moneda\n2026-12-10,cobro,A,100.00,5.00,PEN\n2026-12-10,cobro,B,200.00,8.00,PEN\n";
        $this->import($csv);

        $sum = $this->getJson('/api/v1/admin/settlements/summary?payment_method_id='.$this->method->id)->assertOk()->json('data');
        $this->assertSame(2, $sum['lines']);
        $this->assertSame(30000, $sum['gross_minor']);
        $this->assertSame(1300, $sum['fee_minor']);
        $this->assertSame(28700, $sum['net_minor']);
    }

    /** D3: un importe con separador de miles no debe perder magnitud. */
    public function test_thousands_separator_is_parsed_without_losing_magnitude(): void
    {
        $this->payment('MP-TH', 125000);   // «1,250» = mil doscientos cincuenta (antes se leía 1.25)
        $this->payment('MP-EU', 125075);   // «1.250,75» formato europeo
        $this->payment('MP-US', 125075);   // «1,250.75» formato US

        $csv = implode("\n", [
            'fecha,tipo,external_id,bruto,comision,moneda',
            '2026-12-10,cobro,MP-TH,"1,250",0,PEN',
            '2026-12-10,cobro,MP-EU,"1.250,75",0,PEN',
            '2026-12-10,cobro,MP-US,"1,250.75",0,PEN',
        ]);

        $sum = $this->import($csv);
        $this->assertSame(3, $sum['matched']);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-TH', 'gross_minor' => 125000, 'status' => 'matched']);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-EU', 'gross_minor' => 125075, 'status' => 'matched']);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-US', 'gross_minor' => 125075, 'status' => 'matched']);
    }

    /** D4: un cobro no cuadra con un pago en otra moneda ni con uno ya revertido. */
    public function test_charge_does_not_match_a_different_currency_or_a_reversed_payment(): void
    {
        // Mismo id externo pero el pago está en USD → no es el mismo cobro.
        $this->paymentWith('MP-USD', 45000, 'USD', 'reported');
        // Pago rechazado → no es un ingreso vigente (igual que refunded/charged_back, excluidos por el mismo filtro).
        $this->paymentWith('MP-REJ', 45000, 'PEN', 'rejected', ['rejection_reason' => 'tarjeta rechazada']);

        $csv = implode("\n", [
            'fecha,tipo,external_id,bruto,comision,moneda',
            '2026-12-10,cobro,MP-USD,450.00,0,PEN',
            '2026-12-10,cobro,MP-REJ,450.00,0,PEN',
        ]);

        $sum = $this->import($csv);
        $this->assertSame(0, $sum['matched']);
        $this->assertSame(2, $sum['unmatched']);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-USD', 'status' => 'unmatched']);
        $this->assertDatabaseHas('payment_settlement_lines', ['external_id' => 'MP-REJ', 'status' => 'unmatched']);
    }

    public function test_bad_header_is_rejected(): void
    {
        $this->postJson('/api/v1/admin/settlements/import', [
            'payment_method_id' => $this->method->id, 'csv' => "foo,bar\n1,2\n",
        ])->assertStatus(422);
    }

    public function test_import_requires_validate_permission(): void
    {
        $this->actAs($this->makeUser(['support'], mfa: true));
        $this->postJson('/api/v1/admin/settlements/import', [
            'payment_method_id' => $this->method->id,
            'csv' => "fecha,tipo,external_id,bruto,comision,moneda\n2026-12-10,cobro,Z,1.00,0,PEN\n",
        ])->assertStatus(403);
    }
}
