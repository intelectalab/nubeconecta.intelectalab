<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Modules\Identity\Models\Organization;
use App\Modules\Orders\Services\CartService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * API pública del carrito de hosting (M-ORD, Tramo 1, historia 346). Cubre el flujo
 * (crear, agregar plan, leer), que el precio lo fija el servidor (RN-ORD-019), que un
 * cupón de otra marca se rechaza (422), el cuadre de totales y el aislamiento por organización.
 */
final class PublicCartTest extends IdentityTestCase
{
    private string $org;

    private string $brand;

    private string $product;

    private string $plan;

    protected function setUp(): void
    {
        parent::setUp();
        // Origen externo (no stateful): las rutas públicas del carrito no usan sesión ni CSRF.
        $this->withHeaders(['Origin' => 'https://tienda-publica.test', 'Accept' => 'application/json']);

        $this->org = (string) Organization::query()->value('id');
        DB::table('tax_rates')->insert([
            'organization_id' => $this->org, 'code' => 'igv', 'name' => 'IGV',
            'rate_percent' => '18.0000', 'effective_from' => '2011-03-01',
        ]);
        [$this->brand] = $this->seedBrand('A');
        [$this->product, $this->plan] = $this->seedHostingPlan($this->brand, 'HOSTA', 10000);
    }

    public function test_create_add_and_read_cart_flow(): void
    {
        $create = $this->postJson('/api/v1/public/carts', ['brand' => 'brand-a', 'currency' => 'PEN'])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'total' => ['currency', 'amount_minor']], 'token']);
        $token = $create->json('token');
        $this->assertIsString($token);
        $this->assertSame(0, $create->json('data.total.amount_minor'));

        $add = $this->postJson("/api/v1/public/carts/{$token}/items", ['product_id' => $this->product, 'plan_id' => $this->plan])
            ->assertCreated();
        $add->assertJsonPath('data.subtotal.amount_minor', 10000)
            ->assertJsonPath('data.tax.amount_minor', 1800)
            ->assertJsonPath('data.total.amount_minor', 11800)
            ->assertJsonPath('data.items.0.plan_id', $this->plan);

        $this->getJson("/api/v1/public/carts/{$token}")
            ->assertOk()
            ->assertJsonPath('data.total.amount_minor', 11800)
            ->assertJsonCount(1, 'data.items');
    }

    public function test_a_price_sent_by_the_browser_is_ignored(): void
    {
        $token = $this->postJson('/api/v1/public/carts', ['brand' => 'brand-a', 'currency' => 'PEN'])->json('token');

        // El navegador intenta imponer precio 1; el servidor usa el del catálogo (RN-ORD-019).
        $this->postJson("/api/v1/public/carts/{$token}/items", [
            'product_id' => $this->product, 'plan_id' => $this->plan,
            'unit_price_minor' => 1, 'amount' => ['amount_minor' => 1], 'total_minor' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.items.0.unit_price.amount_minor', 10000)
            ->assertJsonPath('data.total.amount_minor', 11800);
    }

    public function test_a_coupon_from_another_brand_is_rejected(): void
    {
        [$brandB] = $this->seedBrand('B');
        DB::table('coupons')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'code' => 'SOLO-B',
            'discount_type' => 'percent', 'discount_percent' => '10', 'brand_id' => $brandB, 'is_active' => true,
        ]);

        $token = $this->postJson('/api/v1/public/carts', ['brand' => 'brand-a', 'currency' => 'PEN'])->json('token');
        $this->postJson("/api/v1/public/carts/{$token}/items", ['product_id' => $this->product, 'plan_id' => $this->plan])->assertCreated();

        $this->postJson("/api/v1/public/carts/{$token}/coupon", ['code' => 'SOLO-B'])->assertStatus(422);
    }

    public function test_total_equals_subtotal_minus_discount_plus_tax(): void
    {
        DB::table('coupons')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'code' => 'BIENVENIDA',
            'discount_type' => 'percent', 'discount_percent' => '10', 'brand_id' => null, 'is_active' => true,
        ]);
        $token = $this->postJson('/api/v1/public/carts', ['brand' => 'brand-a', 'currency' => 'PEN'])->json('token');
        $this->postJson("/api/v1/public/carts/{$token}/items", ['product_id' => $this->product, 'plan_id' => $this->plan])->assertCreated();

        $res = $this->postJson("/api/v1/public/carts/{$token}/coupon", ['code' => 'BIENVENIDA'])->assertOk();
        $data = $res->json('data');
        $this->assertSame(10000, $data['subtotal']['amount_minor']);
        $this->assertSame(1000, $data['discount']['amount_minor']);        // 10% de 10000
        $this->assertSame(1620, $data['tax']['amount_minor']);             // IGV sobre 9000
        $this->assertSame(10620, $data['total']['amount_minor']);
        $this->assertSame(
            $data['subtotal']['amount_minor'] - $data['discount']['amount_minor'] + $data['tax']['amount_minor'],
            $data['total']['amount_minor'],
        );
        $this->assertNotNull($res->json('data.coupon_id'));
    }

    public function test_an_unavailable_plan_cannot_be_added(): void
    {
        $token = $this->postJson('/api/v1/public/carts', ['brand' => 'brand-a', 'currency' => 'PEN'])->json('token');
        // Producto no vendible en línea / plan inexistente → 422.
        $this->postJson("/api/v1/public/carts/{$token}/items", ['product_id' => (string) Str::uuid(), 'plan_id' => (string) Str::uuid()])
            ->assertStatus(422);
    }

    public function test_a_cart_token_is_scoped_to_its_organization(): void
    {
        $service = app(CartService::class);
        app(CurrentOrganization::class)->set($this->org);
        ['token' => $token] = $service->create('brand-a', 'PEN');

        // Otra organización no resuelve el carrito por su token (scope global): 404.
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'cart-http-iso', 'country' => 'PE'])->id;
        app(CurrentOrganization::class)->set($orgB);
        $this->expectException(ProblemException::class);
        $service->findByToken($token);
    }

    /** @return array{0: string} código de marca 'brand-<suf>' minúsculo */
    private function seedBrand(string $suffix): array
    {
        $legalEntityId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $legalEntityId, 'organization_id' => $this->org,
            'legal_name' => "Emisora {$suffix}", 'tax_id' => '20'.random_int(100000000, 999999999),
        ]);
        $brandId = (string) Str::uuid();
        $code = 'brand-'.strtolower($suffix);
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $this->org, 'code' => $code,
            'name' => "Marca {$suffix}", 'status' => 'active', 'default_legal_entity_id' => $legalEntityId,
        ]);

        return [$brandId];
    }

    /** @return array{0: string, 1: string} [product_id, plan_id] de un hosting vendible en línea con precio NETO en PEN */
    private function seedHostingPlan(string $brandId, string $code, int $netMinor): array
    {
        $categoryId = (string) Str::uuid();
        DB::table('product_categories')->insert([
            'id' => $categoryId, 'organization_id' => $this->org,
            'code' => 'cat-'.strtolower($code), 'name' => 'Hosting', 'kind' => 'shared_hosting',
        ]);
        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId, 'organization_id' => $this->org, 'code' => $code, 'category_id' => $categoryId,
            'brand_id' => $brandId, 'name' => 'Hosting Emprendedor', 'billing_type' => 'recurring',
            'is_active' => true, 'sellable_online' => true,
        ]);
        DB::table('product_listings')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'product_id' => $productId, 'brand_id' => $brandId,
            'display_name' => json_encode(['es' => 'Hosting Emprendedor']), 'sellable_online' => true,
        ]);
        $planId = (string) Str::uuid();
        DB::table('plans')->insert([
            'id' => $planId, 'organization_id' => $this->org, 'product_id' => $productId,
            'code' => strtolower($code).'-m', 'name' => 'Mensual', 'cycle' => 'monthly', 'is_active' => true,
        ]);
        DB::table('plan_prices')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'plan_id' => $planId,
            'currency' => 'PEN', 'price_minor' => $netMinor, 'setup_fee_minor' => 0, 'effective_from' => now()->subDay()->toDateString(),
        ]);

        return [$productId, $planId];
    }
}
