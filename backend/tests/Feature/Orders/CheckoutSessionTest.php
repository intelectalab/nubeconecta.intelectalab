<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\User;
use App\Modules\Orders\Services\CartService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;

/**
 * Confirmación de la compra en línea (M-ORD, Tramo 3a, historia 348): el carrito con sesión de
 * cliente se vuelve una checkout_session con el total congelado, términos y captcha, una sola
 * compra activa por carrito, idempotencia y reglas de revisión manual. No cobra (eso es el 3b).
 */
final class CheckoutSessionTest extends SalesFlowTestCase
{
    private User $client;

    private string $cartToken;

    protected function setUp(): void
    {
        parent::setUp();
        // El hosting debe ser vendible en línea y estar listado para la marca (lo exige el carrito).
        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        DB::table('product_listings')
            ->where(['organization_id' => $this->org(), 'product_id' => $this->hostingProduct, 'brand_id' => $this->brand])
            ->update(['sellable_online' => true]);

        // Un carrito con el hosting, armado por el servicio (como lo haría la web).
        $cart = app(CartService::class);
        app(CurrentOrganization::class)->set($this->org());
        ['token' => $this->cartToken] = $cart->create('marca-a', 'PEN');
        $cart->addItem($cart->findByToken($this->cartToken), ['product_id' => $this->hostingProduct, 'plan_id' => $this->monthly]);

        $this->client = $this->portalUser($this->rucCustomer, 'portal@cliente.test');
        $this->grantOrderPermissions();
        $this->actAs($this->client);
    }

    public function test_confirm_cart_creates_a_checkout_session(): void
    {
        $res = $this->postJson('/api/v1/portal/checkout-sessions', [
            'cart_token' => $this->cartToken, 'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertCreated();
        $res->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.total.amount_minor', 2348)   // 1990 neto + IGV 358
            ->assertJsonCount(1, 'data.items');

        $this->assertSame(1, DB::table('checkout_sessions')->where('cart_id', DB::table('carts')->where('token_hash', hash('sha256', $this->cartToken))->value('id'))->count());
    }

    public function test_only_one_active_checkout_per_cart(): void
    {
        $this->confirm()->assertCreated();
        $this->confirm()->assertStatus(409);
    }

    public function test_same_idempotency_key_returns_the_same_session(): void
    {
        $first = $this->confirm(['Idempotency-Key' => 'cs-001'])->assertCreated()->json('data.id');
        $second = $this->confirm(['Idempotency-Key' => 'cs-001'])->assertCreated()->json('data.id');
        $this->assertSame($first, $second);
        $this->assertSame(1, DB::table('checkout_sessions')->count());
    }

    public function test_goes_to_manual_review_when_total_exceeds_the_rule(): void
    {
        $this->setSetting('orders.online.manual_review_rules', [
            'max_total_minor' => ['PEN' => 1, 'USD' => null], 'max_domains' => null, 'country_mismatch' => false, 'disposable_email' => false,
        ]);
        $this->confirm()->assertCreated()->assertJsonPath('data.status', 'manual_review')->assertJsonPath('data.needs_review', true);
    }

    public function test_an_empty_cart_cannot_be_confirmed(): void
    {
        $empty = app(CartService::class);
        app(CurrentOrganization::class)->set($this->org());
        ['token' => $token] = $empty->create('marca-a', 'PEN');
        $this->actAs($this->client);
        $this->postJson('/api/v1/portal/checkout-sessions', [
            'cart_token' => $token, 'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ])->assertStatus(422);
    }

    public function test_terms_must_be_accepted(): void
    {
        $this->postJson('/api/v1/portal/checkout-sessions', [
            'cart_token' => $this->cartToken, 'accept_terms' => false, 'accepted_legal_document_version_ids' => [],
        ])->assertStatus(422);
    }

    public function test_cancel_a_checkout_session(): void
    {
        $id = $this->confirm()->assertCreated()->json('data.id');
        $this->postJson("/api/v1/portal/checkout-sessions/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    /** @param array<string, string> $headers */
    private function confirm(array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/portal/checkout-sessions', [
            'cart_token' => $this->cartToken, 'accept_terms' => true, 'accepted_legal_document_version_ids' => [],
        ], $headers);
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }

    /** customer_admin necesita poder crear y ver compras en línea. */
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
