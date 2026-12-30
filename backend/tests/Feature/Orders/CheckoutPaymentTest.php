<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\User;
use App\Modules\Orders\Services\CartService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/**
 * Cobro y cumplimiento de la compra en línea (M-ORD, Tramo 3b, historia 349): la compra confirmada
 * se cobra con tarjeta (Mercado Pago sandbox) por su total CONGELADO; al pagarse se emite el
 * comprobante, se crea el pedido y el servicio pendiente, y la `checkout_session` queda `completed`.
 * Reusa el cumplimiento de autoservicio ya probado; el dominio queda como tarea asistida.
 */
final class CheckoutPaymentTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private User $client;

    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();

        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        DB::table('product_listings')
            ->where(['organization_id' => $this->org(), 'product_id' => $this->hostingProduct, 'brand_id' => $this->brand])
            ->update(['sellable_online' => true]);

        // Carrito con el hosting (como lo armaría la web).
        $cart = app(CartService::class);
        app(CurrentOrganization::class)->set($this->org());
        ['token' => $token] = $cart->create('marca-a', 'PEN');
        $cart->addItem($cart->findByToken($token), ['product_id' => $this->hostingProduct, 'plan_id' => $this->monthly]);

        $this->client = $this->portalUser($this->rucCustomer, 'portal@cliente.test');
        // El pago exige correo verificado (CHECK del esquema para awaiting_payment).
        DB::table('users')->where('id', $this->client->id)->update(['email_verified_at' => now()]);
        $this->grantOrderPermissions();
        $this->actAs($this->client);

        $this->sessionId = $this->postJson('/api/v1/portal/checkout-sessions', [
            'cart_token' => $token, 'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertCreated()->json('data.id');
    }

    public function test_pay_drafts_the_frozen_total_and_moves_to_awaiting_payment(): void
    {
        $res = $this->postJson("/api/v1/portal/checkout-sessions/{$this->sessionId}/pay")->assertOk();
        $res->assertJsonPath('data.amount_minor', 2348)   // 1990 neto + IGV 358, congelado
            ->assertJsonPath('data.currency', 'PEN')
            ->assertJsonPath('data.checkout_session.status', 'awaiting_payment');
        $this->assertNotEmpty($res->json('data.redirect_url'));

        // Un borrador de autoservicio ligado a la sesión, por el total congelado.
        $invoice = DB::table('invoices')->whereRaw("custom->>'checkout_session_id' = ?", [$this->sessionId])->first();
        $this->assertNotNull($invoice);
        $this->assertSame([2348, 'draft'], [(int) $invoice->total_minor, $invoice->status]);
    }

    public function test_paying_completes_the_session_and_creates_the_order(): void
    {
        $this->postJson("/api/v1/portal/checkout-sessions/{$this->sessionId}/pay")->assertOk();

        // El cliente paga en Mercado Pago → webhook firmado → confirmación y cumplimiento.
        $this->payLast('7001');

        $session = DB::table('checkout_sessions')->where('id', $this->sessionId)->first();
        $this->assertSame('completed', $session->status);
        $this->assertNotNull($session->order_id);
        $this->assertNotNull($session->payment_id);
        $this->assertNotNull($session->paid_at);

        $order = DB::table('orders')->where('id', $session->order_id)->first();
        $this->assertSame(['approved', $this->rucCustomer], [$order->status, $order->customer_id]);

        // El comprobante quedó emitido y pagado.
        $invoice = DB::table('invoices')->whereRaw("custom->>'checkout_session_id' = ?", [$this->sessionId])->first();
        $this->assertSame('paid', $invoice->status);
    }

    public function test_paying_twice_reuses_the_same_draft(): void
    {
        $this->postJson("/api/v1/portal/checkout-sessions/{$this->sessionId}/pay")->assertOk();
        $this->postJson("/api/v1/portal/checkout-sessions/{$this->sessionId}/pay")->assertOk();

        $this->assertSame(1, DB::table('invoices')->whereRaw("custom->>'checkout_session_id' = ?", [$this->sessionId])->count());
    }

    public function test_a_cancelled_session_cannot_be_paid(): void
    {
        $this->postJson("/api/v1/portal/checkout-sessions/{$this->sessionId}/cancel")->assertOk();
        $this->postJson("/api/v1/portal/checkout-sessions/{$this->sessionId}/pay")->assertStatus(409);
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }

    private function grantOrderPermissions(): void
    {
        $role = DB::table('roles')->where('code', 'customer_admin')->where('organization_id', $this->org())->value('id');
        foreach (['portal.order.create', 'portal.order.view'] as $code) {
            $permission = DB::table('permissions')->where('code', $code)->value('id');
            if ($role !== null && $permission !== null) {
                DB::table('role_permissions')->insertOrIgnore([
                    'organization_id' => $this->org(), 'role_id' => $role, 'permission_id' => $permission,
                ]);
            }
        }
    }
}
