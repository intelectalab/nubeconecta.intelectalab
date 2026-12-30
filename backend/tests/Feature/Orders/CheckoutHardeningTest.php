<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Orders\Contracts\OnlineGuestGateway;
use App\Modules\WebConnector\Services\OnlineGuestGatewayAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/**
 * Endurecimiento de la compra en línea (revisión 30-dic): seguridad e integridad de cobro.
 *  - Fuerza bruta del código de verificación de correo (se invalida al tope de intentos).
 *  - Una confirmación inválida no deja una ficha de cliente huérfana.
 *  - Cada línea de plan es de una unidad (no se cobra de más).
 *  - Editar el carrito vence la compra confirmada (el total de Pago nunca difiere del cobro).
 *  - Una compra pagada convierte el carrito y bloquea una segunda; no se anula con pago en curso.
 *  - Un dominio comprado deja SIEMPRE tarea de registro, aun con activación automática.
 */
final class CheckoutHardeningTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private string $cartToken;

    private object $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();
        $this->withHeaders(['Origin' => 'https://tienda.test', 'Accept' => 'application/json']);

        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        DB::table('product_listings')
            ->where(['organization_id' => $this->org(), 'product_id' => $this->hostingProduct, 'brand_id' => $this->brand])
            ->update(['sellable_online' => true]);

        // Registrador simulado (siempre «disponible»): se enlaza ANTES de cualquier request, porque
        // CartService es `scoped` y captura el DomainLookup al resolverse. Inocuo para las demás pruebas.
        $this->app->instance(DomainLookup::class, new class implements DomainLookup
        {
            public function lookup(string $label, string $tld): array
            {
                return ['status' => 'available', 'whois' => null, 'protocol' => 'rdap'];
            }
        });

        $this->cartToken = $this->postJson('/api/v1/public/carts', ['brand' => 'marca-a', 'currency' => 'PEN'])->assertCreated()->json('token');
        $this->postJson("/api/v1/public/carts/{$this->cartToken}/items", ['product_id' => $this->hostingProduct, 'plan_id' => $this->monthly])->assertCreated();

        $real = app(OnlineGuestGatewayAdapter::class);
        $this->gateway = new class($real) implements OnlineGuestGateway
        {
            public ?string $code = null;

            public function __construct(private readonly OnlineGuestGateway $inner) {}

            public function findOrCreateCustomer(array $buyer, string $brandId, string $currency): string
            {
                return $this->inner->findOrCreateCustomer($buyer, $brandId, $currency);
            }

            public function sendEmailVerificationCode(string $customerId, string $brandId, string $email, string $code): void
            {
                $this->code = $code;
            }
        };
        $this->app->instance(OnlineGuestGateway::class, $this->gateway);
    }

    public function test_brute_force_invalidates_the_verification_code(): void
    {
        $id = $this->confirm();
        $wrong = $this->gateway->code === '000000' ? '111111' : '000000';

        // 5 intentos fallidos (tope por defecto): al llegar, el código queda invalidado.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $wrong])->assertStatus(422);
        }

        $session = DB::table('checkout_sessions')->where('id', $id)->first();
        $this->assertSame(5, (int) $session->email_verification_attempts);
        $this->assertNull($session->email_verification_code_hash, 'El código se invalida al llegar al tope de intentos.');

        // Incluso el código correcto ya no sirve: hay que pedir uno nuevo.
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => (string) $this->gateway->code])
            ->assertStatus(422);
    }

    public function test_an_invalid_confirmation_does_not_create_a_customer(): void
    {
        // Carrito vacío + datos de un comprador nuevo: la confirmación debe fallar SIN crear la ficha.
        $empty = $this->postJson('/api/v1/public/carts', ['brand' => 'marca-a', 'currency' => 'PEN'])->assertCreated()->json('token');
        $email = 'huerfano@example.com';

        $this->postJson('/api/v1/public/checkout-sessions', [
            'cart_token' => $empty,
            'name' => 'Comprador Sin Carrito', 'email' => $email,
            'doc_type' => 'dni', 'doc_number' => '87654321',
            'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertStatus(422);

        $this->assertFalse(
            DB::table('customers')->whereRaw('lower(email) = ?', [$email])->exists(),
            'Una confirmación inválida no debe dejar una ficha de cliente.'
        );
    }

    public function test_a_plan_line_is_always_one_unit(): void
    {
        // Pedir 5 unidades de un plan no cobra 5: el cumplimiento crea un servicio por línea.
        $token = $this->postJson('/api/v1/public/carts', ['brand' => 'marca-a', 'currency' => 'PEN'])->json('token');
        $this->postJson("/api/v1/public/carts/{$token}/items", ['product_id' => $this->hostingProduct, 'plan_id' => $this->monthly, 'quantity' => 5])
            ->assertCreated()
            ->assertJsonPath('data.total.amount_minor', 2348);   // 1990 neto + IGV 358, una sola unidad

        $qty = DB::table('cart_items as ci')->join('carts as c', 'c.id', '=', 'ci.cart_id')
            ->where('c.token_hash', hash('sha256', $token))->value('ci.quantity');
        $this->assertSame(1.0, (float) $qty);
    }

    public function test_editing_the_cart_expires_the_confirmed_session(): void
    {
        $id = $this->confirm();
        $this->assertSame('open', DB::table('checkout_sessions')->where('id', $id)->value('status'));

        // Cambiar el carrito tras confirmar vence la compra: Pago no puede mostrar un total viejo.
        $this->postJson("/api/v1/public/carts/{$this->cartToken}/items", ['product_id' => $this->hostingProduct, 'plan_id' => $this->monthly])->assertCreated();

        $this->assertSame('expired', DB::table('checkout_sessions')->where('id', $id)->value('status'));
    }

    public function test_a_completed_purchase_converts_the_cart_and_blocks_a_second(): void
    {
        $id = $this->confirm();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])->assertOk();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();
        $this->payLast('9101');

        $this->assertSame('completed', DB::table('checkout_sessions')->where('id', $id)->value('status'));
        $this->assertSame('converted', DB::table('carts')->where('token_hash', hash('sha256', $this->cartToken))->value('status'));

        // El carrito ya no está abierto: no admite otra compra ni otro cobro.
        $this->postJson('/api/v1/public/checkout-sessions', [
            'cart_token' => $this->cartToken,
            'name' => 'Comprador Invitado', 'email' => 'invitado@example.com',
            'doc_type' => 'dni', 'doc_number' => '12345678',
            'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertStatus(404);
    }

    public function test_cancel_is_rejected_once_payment_started(): void
    {
        $id = $this->confirm();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])->assertOk();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();

        // Con pago en curso ya no se anula (evita "anular aquí y pagar en la pestaña de la pasarela").
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/cancel", ['cart_token' => $this->cartToken])->assertStatus(400);
    }

    public function test_a_bought_domain_creates_a_registration_task_even_with_auto_activate(): void
    {
        config(['hub.services.auto_activate' => true]);   // el hueco: sin tarea, nadie registraría el dominio

        // Dominio colgado del hosting en el carrito (insertado directo para no depender del registrador
        // de red; el flujo de pago lo arrastra igual: lo congela el snapshot y llega al cumplimiento).
        $cart = DB::table('carts')->where('token_hash', hash('sha256', $this->cartToken))->first();
        $hostingItem = DB::table('cart_items')->where('cart_id', $cart->id)->whereNotNull('plan_id')->value('id');
        DB::table('cart_items')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $cart->organization_id, 'cart_id' => $cart->id,
            'product_id' => $this->hostingProduct, 'plan_id' => null, 'parent_item_id' => $hostingItem,
            'quantity' => '1.000', 'unit_price_minor' => 5000, 'currency' => 'PEN',
            'domain_name' => 'miempresa.com', 'domain_action' => 'register', 'availability_checked_at' => now(),
            'config' => json_encode(['tld' => 'com', 'domain_action' => 'register', 'years' => 1]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $id = $this->confirm();   // recalcula el carrito (incluye el dominio) y congela el snapshot
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])->assertOk();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();
        $this->payLast('9201');

        $task = DB::table('tasks')->where('title', 'like', 'Registrar dominio%')->first();
        $this->assertNotNull($task, 'Un dominio comprado deja tarea de registro aunque los servicios se activen solos.');
        $this->assertStringContainsString('miempresa.com', (string) $task->description);
    }

    public function test_full_domain_purchase_via_cart_with_simulated_registrar(): void
    {
        // Prueba en dev del camino COMPLETO por HTTP con el registrador simulado: gate ON, agregar el
        // dominio por la API del carrito, pagar (MP fake) y comprobar el cumplimiento (pedido, servicio
        // de hosting, línea de dominio en la factura, y la tarea de registro del dominio).
        $this->enableSimulatedRegistrar();

        $hostingItem = DB::table('cart_items as ci')->join('carts as c', 'c.id', '=', 'ci.cart_id')
            ->where('c.token_hash', hash('sha256', $this->cartToken))->value('ci.id');
        $add = $this->postJson("/api/v1/public/carts/{$this->cartToken}/items", [
            'domain_name' => 'miempresa.com', 'domain_action' => 'register', 'years' => 1, 'parent_item_id' => $hostingItem,
        ]);
        $add->assertCreated();
        $domainLine = collect($add->json('data.items'))->firstWhere('domain_action', 'register');
        $this->assertNotNull($domainLine, 'El dominio se agrega al carrito por la API (registrador simulado).');
        $this->assertSame('miempresa.com', $domainLine['domain_name']);

        $id = $this->confirm();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/verify-email", ['cart_token' => $this->cartToken, 'code' => $this->gateway->code])->assertOk();
        $this->postJson("/api/v1/public/checkout-sessions/{$id}/pay", ['cart_token' => $this->cartToken])->assertOk();
        $this->payLast('9301');

        $session = DB::table('checkout_sessions')->where('id', $id)->first();
        $this->assertSame('completed', $session->status);
        $this->assertNotNull($session->order_id);

        // Servicio de hosting creado.
        $this->assertTrue(DB::table('services')->where('customer_id', $session->customer_id)->exists());
        // La factura incluye la línea del dominio cobrada.
        $invoice = DB::table('invoices')->whereRaw("custom->>'checkout_session_id' = ?", [$id])->first();
        $this->assertNotNull($invoice);
        $this->assertTrue(
            DB::table('invoice_items')->where('invoice_id', $invoice->id)->where('description', 'like', 'Dominio %')->exists(),
            'La factura tiene una línea por el dominio.'
        );
        // Y la tarea para registrarlo en el registrador.
        $task = DB::table('tasks')->where('title', 'like', 'Registrar dominio%')->first();
        $this->assertNotNull($task, 'Se crea la tarea de registro del dominio comprado.');
        $this->assertStringContainsString('miempresa.com', (string) $task->description);
    }

    private function enableSimulatedRegistrar(): void
    {
        $registrar = (string) Str::uuid();
        DB::table('providers')->insert([
            'id' => $registrar, 'organization_id' => $this->org(), 'code' => 'SIMREG', 'name' => 'Registrador simulado', 'type' => 'registrar',
        ]);
        // El DatabaseSeeder puede traer ya una extensión .com: apúntala a este registrador (si no, créala).
        $ext = DB::table('domain_extensions')->where('organization_id', $this->org())->where('tld', 'com')->first();
        if ($ext === null) {
            DB::table('domain_extensions')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $this->org(), 'tld' => 'com',
                'default_registrar_id' => $registrar, 'sellable_online' => true, 'is_active' => true, 'allows_transfer_in' => true,
            ]);
        } else {
            DB::table('domain_extensions')->where('id', $ext->id)
                ->update(['default_registrar_id' => $registrar, 'sellable_online' => true, 'is_active' => true, 'allows_transfer_in' => true]);
        }
        DB::table('domain_tld_prices')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org(), 'tld' => 'com', 'provider_id' => $registrar,
            'operation' => 'register', 'years' => 1, 'cost_minor' => 1000, 'cost_currency' => 'USD',
            'price_minor' => 5000, 'currency' => 'PEN', 'effective_from' => now()->subMonth()->toDateString(),
        ]);
        $this->setSetting('orders.online.domain_purchase_enabled', true);
    }

    private function confirm(): string
    {
        return $this->postJson('/api/v1/public/checkout-sessions', [
            'cart_token' => $this->cartToken,
            'name' => 'Comprador Invitado', 'email' => 'invitado@example.com',
            'doc_type' => 'dni', 'doc_number' => '12345678',
            'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertCreated()->json('data.id');
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }
}
