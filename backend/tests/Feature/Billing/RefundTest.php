<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\CardGatewayConnector;
use App\Modules\Billing\Events\PaymentRefunded;
use App\Modules\Billing\Listeners\IssueCreditNoteOnRefund;
use App\Modules\Billing\Models\PaymentMethod;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Identity\Services\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery;

/** Reembolsos (franja 1): reembolso total de un cobro con tarjeta, con permiso billing.refund.authorize + MFA reciente. */
final class RefundTest extends SalesFlowTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    /** Comprobante emitido (9 500 + IGV = 11 210) cobrado por completo con tarjeta (pasarela), validado. */
    private function paidCardPayment(): array
    {
        $order = $this->approvedOrder(items: [['plan_id' => $this->hourly]]);
        $invoiceId = DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$order['id']])->value('id');
        $invoice = $this->postJson("/api/v1/admin/invoices/{$invoiceId}/issue", [], $this->key())->assertOk()->json('data');

        $method = PaymentMethod::query()->where('code', 'card_gateway')->firstOrFail();
        $payment = app(PaymentService::class)->recordGatewayPayment(
            $method, $this->rucCustomer, $invoice['total_minor'], 'PEN', 'MP-PAY-123', 350,
            [['invoice_id' => $invoice['id'], 'amount_minor' => $invoice['total_minor']]],
        );

        return ['payment_id' => $payment->id, 'invoice' => $invoice];
    }

    private function fakeGateway(string $status, ?string $externalId): void
    {
        $this->fakeGatewaySequence([['status' => $status, 'external_id' => $externalId]]);
    }

    /** @param list<array{status: string, external_id: ?string}> $results refund() devuelve cada resultado en orden */
    private function fakeGatewaySequence(array $results): void
    {
        $gateway = Mockery::mock(CardGatewayConnector::class);
        $gateway->shouldReceive('refund')->andReturn(...$results);
        $this->app->instance(CardGatewayConnector::class, $gateway);
    }

    private function loginWithMfa(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => Totp::code($user->mfa_secret)])->assertOk();
    }

    public function test_full_card_refund_succeeds_reverts_invoice_and_is_idempotent(): void
    {
        Event::fake([PaymentRefunded::class]);
        ['payment_id' => $paymentId, 'invoice' => $invoice] = $this->paidCardPayment();
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice['id'])->value('status'));

        $this->fakeGateway('succeeded', 'MP-REFUND-9');
        $this->loginWithMfa($this->makeUser(['admin'], self::PASSWORD, mfa: true));

        $refund = $this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'Cobro duplicado del cliente'], $this->key())
            ->assertCreated()->json('data');
        $this->assertSame(['succeeded', 'MP-REFUND-9', $invoice['total_minor']], [$refund['status'], $refund['external_id'], $refund['amount_minor']]);

        // El pago queda reembolsado y el comprobante recupera su saldo.
        $payment = DB::table('payments')->where('id', $paymentId)->first(['status', 'refunded_at', 'refund_authorized_by', 'external_id']);
        $this->assertSame('refunded', $payment->status);
        $this->assertNotNull($payment->refunded_at);
        $this->assertNotNull($payment->refund_authorized_by);
        $this->assertSame('MP-PAY-123', $payment->external_id); // conserva el id del cobro en la pasarela
        $inv = DB::table('invoices')->where('id', $invoice['id'])->first(['status', 'balance_minor', 'paid_at']);
        $this->assertSame(['issued', $invoice['total_minor']], [$inv->status, (int) $inv->balance_minor]);
        $this->assertNull($inv->paid_at);
        $this->assertTrue(DB::table('audit_events')->where('action', 'payment.refunded')->where('entity_id', $paymentId)->exists());
        Event::assertDispatched(PaymentRefunded::class);

        // Un pago ya reembolsado no se reembolsa otra vez (su estado dejó de ser validado).
        $this->assertProblem($this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'otra vez'], $this->key()), 409, 'invalid_transition');
    }

    public function test_full_refund_issues_credit_note_over_the_invoice(): void
    {
        // La emisora necesita una serie activa de nota de crédito para que el reembolso la emita.
        $this->postJson('/api/v1/admin/document-series', ['legal_entity_id' => $this->entity, 'document_type' => 'credit_note', 'series' => 'FC01'])->assertCreated();
        ['payment_id' => $paymentId, 'invoice' => $invoice] = $this->paidCardPayment();

        $this->fakeGateway('succeeded', 'MP-REFUND-NC');
        $this->loginWithMfa($this->makeUser(['admin'], self::PASSWORD, mfa: true));
        $this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'Devolución al cliente'], $this->key())
            ->assertCreated();

        // El reembolso (PaymentRefunded) emite la nota de crédito (motivo 06, total) que anula el comprobante.
        $note = DB::table('invoices')->where('references_invoice_id', $invoice['id'])->where('type', 'credit_note')->first(['total_minor', 'custom']);
        $this->assertNotNull($note, 'El reembolso debe emitir una nota de crédito.');
        $this->assertSame($invoice['total_minor'], (int) $note->total_minor);
        $this->assertSame('06', json_decode((string) $note->custom, true)['note_reason_code'] ?? null);

        $inv = DB::table('invoices')->where('id', $invoice['id'])->first(['status', 'balance_minor']);
        $this->assertSame(['void', 0], [$inv->status, (int) $inv->balance_minor]);

        // Idempotente: reejecutar el listener no duplica la nota (ya hay una vigente).
        $payment = DB::table('payments')->where('id', $paymentId)->first(['organization_id', 'customer_id']);
        $refund = DB::table('payment_refunds')->where('payment_id', $paymentId)->first(['id', 'amount_minor']);
        app(IssueCreditNoteOnRefund::class)->handle(new PaymentRefunded(
            $payment->organization_id, $paymentId, $payment->customer_id, $refund->id, (int) $refund->amount_minor,
        ));
        $this->assertSame(1, DB::table('invoices')->where('references_invoice_id', $invoice['id'])->where('type', 'credit_note')->count());
    }

    public function test_refund_requires_recent_mfa_permission_and_card_payment(): void
    {
        ['payment_id' => $paymentId] = $this->paidCardPayment();

        // Sin MFA reciente (solo sesión): 403 mfa_required.
        $this->actAs($this->admin);
        $this->assertProblem($this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'sin mfa'], $this->key()), 403, 'mfa_required');

        // Con MFA reciente pero sin el permiso (soporte): 403 forbidden.
        $this->loginWithMfa($this->makeUser(['support'], self::PASSWORD, mfa: true));
        $this->assertProblem($this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'sin permiso'], $this->key()), 403, 'forbidden');

        // Un pago que no es cobro con tarjeta de la pasarela no se reembolsa por API.
        $this->actAs($this->admin);
        $inv = $this->approvedOrder(items: [['plan_id' => $this->hourly]]);
        $invoiceId = DB::table('invoices')->whereRaw("custom->>'order_id' = ?", [$inv['id']])->value('id');
        $invoice = $this->postJson("/api/v1/admin/invoices/{$invoiceId}/issue", [], $this->key())->assertOk()->json('data');
        $bankMethod = PaymentMethod::query()->where('code', 'bank_transfer')->value('id');
        $bank = $this->postJson('/api/v1/admin/payments', [
            'customer_id' => $this->rucCustomer, 'payment_method_id' => $bankMethod, 'amount_minor' => $invoice['total_minor'], 'currency' => 'PEN',
            'received_at' => now()->toDateString(), 'validate' => true, 'allocations' => [['invoice_id' => $invoice['id'], 'amount_minor' => $invoice['total_minor']]],
        ], $this->key())->assertCreated()->json('data');

        $this->loginWithMfa($this->makeUser(['admin'], self::PASSWORD, mfa: true));
        $this->assertProblem($this->postJson("/api/v1/admin/payments/{$bank['id']}/refunds", ['reason' => 'no es tarjeta'], $this->key()), 409, 'refund_not_supported');
    }

    public function test_refund_marks_failed_and_keeps_payment_when_gateway_rejects(): void
    {
        ['payment_id' => $paymentId, 'invoice' => $invoice] = $this->paidCardPayment();
        // La pasarela rechaza el primer intento y acepta el segundo.
        $this->fakeGatewaySequence([['status' => 'failed', 'external_id' => null], ['status' => 'succeeded', 'external_id' => 'MP-REFUND-RETRY']]);
        $this->loginWithMfa($this->makeUser(['admin'], self::PASSWORD, mfa: true));

        $this->assertProblem($this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'intento fallido'], $this->key()), 502, 'refund_failed');

        // El pago sigue validado y el comprobante pagado; queda la fila de reembolso fallida con motivo.
        $this->assertSame('validated', DB::table('payments')->where('id', $paymentId)->value('status'));
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice['id'])->value('status'));
        $failed = DB::table('payment_refunds')->where('payment_id', $paymentId)->first(['status', 'failure_reason']);
        $this->assertSame('failed', $failed->status);
        $this->assertNotNull($failed->failure_reason);

        // Tras un fallo se puede reintentar (ya no hay reembolso en curso); la pasarela ahora acepta.
        $this->postJson("/api/v1/admin/payments/{$paymentId}/refunds", ['reason' => 'reintento correcto'], $this->key())
            ->assertCreated()->assertJsonPath('data.status', 'succeeded');
        $this->assertSame('refunded', DB::table('payments')->where('id', $paymentId)->value('status'));
    }
}
