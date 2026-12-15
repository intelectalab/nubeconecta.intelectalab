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
        (new Payment)->forceFill([
            'customer_id' => $this->rucCustomer,
            'payment_method_id' => $this->method->id,
            'status' => 'reported',
            'amount_minor' => $amountMinor,
            'currency' => 'PEN',
            'fee_minor' => 0,
            'external_id' => $externalId,
            'reported_via' => 'webhook',
            'received_at' => now(),
        ])->save();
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
