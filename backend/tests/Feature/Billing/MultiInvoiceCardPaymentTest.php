<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Pago con tarjeta de varias facturas a la vez (T8): un checkout MP, reparto al confirmar. */
final class MultiInvoiceCardPaymentTest extends SalesFlowTestCase
{
    /** @var array<string, array<string, mixed>> */
    private array $mp = [];

    private int $prefs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://api.hub.test',
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.portal_url' => 'https://portal.hub.test',
            'hub.billing.card_gateway.mercadopago.access_token' => 'TEST-token-only',
            'hub.billing.card_gateway.mercadopago.webhook_secret' => 'whsec-test-only',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            if (str_ends_with($r->url(), '/checkout/preferences')) {
                return Http::response(['id' => 'pref-'.(++$this->prefs), 'init_point' => 'https://www.mercadopago.com.pe/checkout/v1/redirect?pref_id=p', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/checkout/v1/redirect?pref_id=p'], 201);
            }
            if (preg_match('#/v1/payments/(\d+)$#', $r->url(), $m) === 1) {
                return isset($this->mp[$m[1]]) ? Http::response($this->mp[$m[1]]) : Http::response(['message' => 'not found'], 404);
            }

            return Http::response([], 500);
        });
    }

    private function invoice(?string $customer = null): string
    {
        $order = $this->approvedOrder($customer, [['plan_id' => $this->hourly]]);
        $id = DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order['id']])->value('id');
        $this->postJson("/api/v1/admin/invoices/{$id}/issue", [], $this->key())->assertOk();

        return $id;
    }

    private function portal(): void
    {
        $this->actAs($this->portalUser($this->rucCustomer, 'pagos@cliente-ruc.pe'));
    }

    private function batch(array $ids): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/portal/card-payments', ['invoice_ids' => $ids], $this->key());
    }

    private function mpPayment(string $id, string $reference, float $amount): void
    {
        $this->mp[$id] = ['id' => (int) $id, 'status' => 'approved', 'status_detail' => 'accredited', 'external_reference' => $reference,
            'transaction_amount' => $amount, 'currency_id' => 'PEN', 'fee_details' => []];
    }

    public function test_batch_checkout_for_two_own_invoices_sums_balances(): void
    {
        $a = $this->invoice();
        $b = $this->invoice();
        $this->portal();
        $data = $this->batch([$a, $b])->assertCreated()->json('data');
        $this->assertSame(22420, $data['amount_minor']);
        $this->assertEqualsCanonicalizing([$a, $b], $data['invoice_ids']);
        $this->assertSame(1, DB::table('payment_checkouts')->count());
        $ref = 'inv:'.implode(',', $data['invoice_ids']).':chk:'.$data['id'];
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkout/preferences') && $r['external_reference'] === $ref && $r['items'][0]['unit_price'] == 224.2);
    }

    public function test_foreign_or_unknown_invoice_in_list_is_404(): void
    {
        $mine = $this->invoice();
        $foreign = $this->invoice($this->dniCustomer);
        $this->portal();
        $this->assertProblem($this->batch([$mine, $foreign]), 404, 'not_found');
        $this->assertProblem($this->batch([$mine, '00000000-0000-4000-8000-000000000000']), 404, 'not_found');
        $this->assertSame(0, DB::table('payment_checkouts')->count());
    }

    public function test_mixed_currencies_are_rejected(): void
    {
        $a = $this->invoice();
        $b = $this->invoice();
        DB::table('invoices')->where('id', $b)->update(['currency' => 'USD']);
        $this->portal();
        $this->assertProblem($this->batch([$a, $b]), 422, 'mixed_currencies');
        $this->assertSame(0, DB::table('payment_checkouts')->count());
    }

    public function test_non_payable_invoices_are_rejected(): void
    {
        $a = $this->invoice();
        $paid = $this->invoice();
        $draft = $this->invoice();
        DB::table('invoices')->where('id', $paid)->update(['status' => 'paid', 'balance_minor' => 0]);
        DB::table('invoices')->where('id', $draft)->update(['status' => 'draft']);
        $this->portal();
        $this->assertProblem($this->batch([$a, $paid]), 409, 'invoice_not_payable');
        $this->assertProblem($this->batch([$a, $draft]), 404, 'not_found');
        $this->batch([$a, $a])->assertStatus(422); // duplicados
        $this->assertSame(0, DB::table('payment_checkouts')->count());
    }

    public function test_confirm_splits_payment_marks_all_paid_and_is_idempotent(): void
    {
        $a = $this->invoice();
        $b = $this->invoice();
        $this->portal();
        $data = $this->batch([$a, $b])->assertCreated()->json('data');
        $ref = 'inv:'.implode(',', $data['invoice_ids']).':chk:'.$data['id'];
        $this->mpPayment('7001', $ref, 224.20);

        $this->postJson("/api/v1/portal/card-payments/{$data['id']}/confirm", ['payment_id' => '7001'])->assertOk()->assertJsonPath('data.status', 'approved');
        foreach ([$a, $b] as $id) {
            $inv = DB::table('invoices')->where('id', $id)->first(['status', 'balance_minor']);
            $this->assertSame(['paid', 0], [$inv->status, (int) $inv->balance_minor]);
        }
        $pay = DB::table('payments')->where('external_id', '7001')->first();
        $this->assertSame(2, DB::table('payment_allocations')->where('payment_id', $pay->id)->count());
        $this->assertSame(22420, (int) DB::table('payment_allocations')->where('payment_id', $pay->id)->sum('amount_minor'));

        // Segunda confirmación (retorno repetido): sin pagos ni asignaciones nuevas.
        $this->postJson("/api/v1/portal/card-payments/{$data['id']}/confirm", ['payment_id' => '7001'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(1, DB::table('payments')->where('external_id', '7001')->count());
        $this->assertSame(2, DB::table('payment_allocations')->where('payment_id', $pay->id)->count());
    }

    public function test_partial_amount_does_not_apply(): void
    {
        $a = $this->invoice();
        $b = $this->invoice();
        $this->portal();
        $data = $this->batch([$a, $b])->assertCreated()->json('data');
        $this->mpPayment('7002', 'inv:'.implode(',', $data['invoice_ids']).':chk:'.$data['id'], 112.10);
        $this->postJson("/api/v1/portal/card-payments/{$data['id']}/confirm", ['payment_id' => '7002'])->assertOk()->assertJsonPath('data.status', 'declined');
        $this->assertSame(0, DB::table('payments')->where('external_id', '7002')->count());
        $this->assertSame(2, DB::table('invoices')->whereIn('id', [$a, $b])->where('balance_minor', 11210)->count());
    }
}
