<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Modules\Orders\Contracts\OnlineGuestGateway;
use App\Modules\WebConnector\Services\OnlineGuestGatewayAdapter;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/**
 * Compra en línea de INVITADO (M-ORD, Tramo 3, prototipo del carrito §25). Sin sesión de portal:
 * el comprador ingresa sus datos, verifica su correo con un código ANTES de pagar, y paga con
 * tarjeta. El token del carrito es su credencial. El acceso al portal y las credenciales nacen AL
 * PAGAR (no en el checkout). El precio lo fija siempre el servidor (total congelado).
 */
final class GuestCheckoutTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private string $cartToken;

    /** Doble del puente de invitado que captura el código enviado al correo (la ficha de cliente la crea el real). */
    private object $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();
        $this->withHeaders(['Origin' => 'https://tienda.test', 'Accept' => 'application/json']);

        // El hosting debe ser vendible en línea y estar listado para la marca (lo exige el carrito).
        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        DB::table('product_listings')
            ->where(['organization_id' => $this->org(), 'product_id' => $this->hostingProduct, 'brand_id' => $this->brand])
            ->update(['sellable_online' => true]);

        // Carrito con el hosting, armado por la API pública (como lo haría la web, sin login).
        $this->cartToken = $this->postJson('/api/v1/public/carts', ['brand' => 'marca-a', 'currency' => 'PEN'])->assertCreated()->json('token');
        $this->postJson("/api/v1/public/carts/{$this->cartToken}/items", ['product_id' => $this->hostingProduct, 'plan_id' => $this->monthly])->assertCreated();

        // Puente de invitado: delega la creación del cliente al real (regla P2) y captura el código.
        $real = app(OnlineGuestGatewayAdapter::class);
        $this->gateway = new class($real) implements OnlineGuestGateway
        {
            public ?string $code = null;

            public ?string $sentTo = null;

            public function __construct(private readonly OnlineGuestGateway $inner) {}

            public function findOrCreateCustomer(array $buyer, string $brandId, string $currency): string
            {
                return $this->inner->findOrCreateCustomer($buyer, $brandId, $currency);
            }

            public function sendEmailVerificationCode(string $customerId, string $brandId, string $email, string $code): void
            {
                $this->code = $code;
                $this->sentTo = $email;
            }
        };
        $this->app->instance(OnlineGuestGateway::class, $this->gateway);
    }

    public function test_guest_confirm_creates_customer_and_unverified_session(): void
    {
        $res = $this->postJson('/api/v1/public/checkout-sessions', $this->buyer())->assertCreated();
        $res->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.email_verification_required', true)
            ->assertJsonPath('data.payable', false)
            ->assertJsonPath('data.total.amount_minor', 2348);   // 1990 neto + IGV 358, congelado

        $session = DB::table('checkout_sessions')->where('id', $res->json('data.id'))->first();
        $this->assertNull($session->user_id, 'La compra de invitado no tiene usuario hasta pagar.');
        $this->assertNotNull($session->customer_id);
        $this->assertNotNull($session->email_verification_code_hash);
        $this->assertSame('invitado@example.com', DB::table('customers')->where('id', $session->customer_id)->value('email'));
        $this->assertNotNull($this->gateway->code, 'Se envió el código de verificación al correo.');
        $this->assertSame('invitado@example.com', $this->gateway->sentTo);
    }

    public function test_guest_cannot_pay_before_verifying_email(): void
    {
        $id = $this->confirm();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertStatus(409);
    }

    public function test_guest_verifies_email_then_can_pay(): void
    {
        $id = $this->confirm();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])
            ->assertOk()->assertJsonPath('data.email_verified', true)->assertJsonPath('data.payable', true);

        $pay = $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();
        $this->assertNotEmpty($pay->json('data.redirect_url'));
        $pay->assertJsonPath('data.checkout_session.status', 'awaiting_payment');
    }

    public function test_verify_email_rejects_a_wrong_code(): void
    {
        $id = $this->confirm();
        $wrong = $this->gateway->code === '000000' ? '111111' : '000000';
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $wrong])->assertStatus(422);
    }

    public function test_the_cart_token_is_the_credential(): void
    {
        $id = $this->confirm();
        $foreign = str_repeat('a', 48);
        $this->getJson("/api/v1/public/checkout-sessions/{$id}?cart_token={$foreign}")->assertStatus(404);
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $foreign])->assertStatus(404);
    }

    public function test_paying_creates_the_portal_user_and_closes_the_session(): void
    {
        $id = $this->confirm();
        // Antes de pagar no existe usuario de portal para el correo del invitado.
        $this->assertFalse(DB::table('users')->whereRaw('lower(email) = ?', ['invitado@example.com'])->exists());

        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])->assertOk();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();
        $this->payLast('8001');

        // Credenciales DESPUÉS del pago: el usuario de portal nace al pagar (listener de autoservicio).
        $this->assertTrue(DB::table('users')->whereRaw('lower(email) = ?', ['invitado@example.com'])->exists());
        $session = DB::table('checkout_sessions')->where('id', $id)->first();
        $this->assertSame('completed', $session->status);
        $this->assertNotNull($session->order_id);
    }

    public function test_the_p2_rule_blocks_a_document_registered_with_another_email(): void
    {
        // rucCustomer (SalesFlowTestCase) ya tiene ese documento; con otro correo, P2 debe cortar.
        $res = $this->postJson('/api/v1/public/checkout-sessions', $this->buyer([
            'doc_type' => 'ruc', 'doc_number' => self::ruc(7), 'email' => 'otro-correo@example.com',
        ]))->assertStatus(422);
        $res->assertJsonValidationErrors(['doc_number']);
    }

    private function confirm(): string
    {
        return $this->postJson('/api/v1/public/checkout-sessions', $this->buyer())->assertCreated()->json('data.id');
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function buyer(array $over = []): array
    {
        return array_merge([
            'cart_token' => $this->cartToken,
            'name' => 'Comprador Invitado', 'email' => 'invitado@example.com',
            'doc_type' => 'dni', 'doc_number' => '12345678',
            'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ], $over);
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }
}
