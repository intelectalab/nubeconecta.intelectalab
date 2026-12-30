<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Modules\Identity\Models\Organization;
use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use App\Modules\Orders\Models\CheckoutSession;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Tramo 0 del carrito (M-ORD): cimientos de datos. Demuestra que las tres tablas
 * existen con el scope por organización y que los CHECK del esquema canónico se
 * respetan a nivel de base (totales cuadrados y emparejamiento dominio/acción).
 */
final class CartTablesTest extends IdentityTestCase
{
    /** Los tres modelos inyectan el filtro organization_id en su consulta base. */
    public function test_cart_models_filter_by_the_current_organization(): void
    {
        $org = (string) Organization::query()->value('id');
        app(CurrentOrganization::class)->set($org);

        foreach ([Cart::class, CartItem::class, CheckoutSession::class] as $class) {
            /** @var Model $model */
            $model = new $class;
            $query = $model->newQuery();

            $this->assertMatchesRegularExpression(
                '/"organization_id"\s*=\s*\?/',
                $query->toSql(),
                "El modelo {$class} no filtra por organization_id.",
            );
            $this->assertContains($org, $query->getBindings(), "El modelo {$class} no ata la organización actual.");
        }
    }

    /** Un carrito de la Org A no existe para la Org B (y al revés). */
    public function test_a_cart_is_invisible_to_another_organization(): void
    {
        $orgA = (string) Organization::query()->value('id');
        $orgB = Organization::query()->create(['name' => 'Inquilino B', 'slug' => 'carrito-iso-b', 'country' => 'PE'])->id;
        $brandA = $this->seedBrand($orgA, 'A');

        app(CurrentOrganization::class)->set($orgA);
        $cart = Cart::query()->create([
            'brand_id' => $brandA,
            'token_hash' => str_repeat('a', 64),
            'currency' => 'PEN',
            'expires_at' => now()->addDay(),
        ]);
        $this->assertSame($orgA, $cart->organization_id, 'El carrito debe heredar la organización actual.');

        app(CurrentOrganization::class)->set($orgB);
        $this->assertNull(Cart::query()->find($cart->id), 'La Org B no debe ver el carrito de la Org A.');
        $this->assertSame(0, Cart::query()->count());

        app(CurrentOrganization::class)->set($orgA);
        $this->assertTrue(Cart::query()->whereKey($cart->id)->exists(), 'La Org A sí ve su propio carrito.');
    }

    /** total_minor = subtotal - descuento + IGV lo garantiza la base. */
    public function test_the_cart_total_balance_check_is_enforced(): void
    {
        $org = (string) Organization::query()->value('id');
        $brand = $this->seedBrand($org, 'T');

        $this->expectException(QueryException::class);
        DB::table('carts')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'brand_id' => $brand,
            'token_hash' => str_repeat('b', 64),
            'currency' => 'PEN',
            'subtotal_minor' => 0,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'total_minor' => 500,            // no cuadra: 500 <> 0 - 0 + 0
            'expires_at' => now()->addDay(),
        ]);
    }

    /** El dominio y su acción van siempre juntos o ninguno (CHECK del esquema). */
    public function test_the_cart_item_domain_pairing_check_is_enforced(): void
    {
        $org = (string) Organization::query()->value('id');
        $brand = $this->seedBrand($org, 'D');
        $product = $this->seedProduct($org, $brand, 'D');

        $cartId = (string) Str::uuid();
        DB::table('carts')->insert([
            'id' => $cartId,
            'organization_id' => $org,
            'brand_id' => $brand,
            'token_hash' => str_repeat('c', 64),
            'currency' => 'PEN',
            'expires_at' => now()->addDay(),
        ]);

        $this->expectException(QueryException::class);
        DB::table('cart_items')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'cart_id' => $cartId,
            'product_id' => $product,
            'quantity' => 1,
            'unit_price_minor' => 1000,
            'currency' => 'PEN',
            'domain_name' => 'ejemplo.pe',   // nombre sin acción: viola (domain_action IS NULL)=(domain_name IS NULL)
            'domain_action' => null,
        ]);
    }

    /** Cadena mínima entidad legal → marca para una organización (como hub_owner). */
    private function seedBrand(string $orgId, string $suffix): string
    {
        $legalEntityId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $legalEntityId, 'organization_id' => $orgId,
            'legal_name' => "Emisora {$suffix}", 'tax_id' => '20'.random_int(100000000, 999999999),
        ]);
        $brandId = (string) Str::uuid();
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $orgId,
            'code' => 'brand-'.strtolower($suffix).'-'.Str::lower(Str::random(6)), 'name' => "Marca {$suffix}",
            'default_legal_entity_id' => $legalEntityId,
        ]);

        return $brandId;
    }

    /** Categoría + producto vendible en línea mínimos para una organización. */
    private function seedProduct(string $orgId, string $brandId, string $suffix): string
    {
        $categoryId = (string) Str::uuid();
        DB::table('product_categories')->insert([
            'id' => $categoryId, 'organization_id' => $orgId,
            'code' => 'cat-'.strtolower($suffix).'-'.Str::lower(Str::random(6)), 'name' => "Hosting {$suffix}", 'kind' => 'shared_hosting',
        ]);
        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId, 'organization_id' => $orgId,
            'code' => 'PROD-'.$suffix.'-'.Str::upper(Str::random(5)), 'category_id' => $categoryId, 'brand_id' => $brandId,
            'name' => "Producto {$suffix}", 'billing_type' => 'recurring', 'sellable_online' => true,
        ]);

        return $productId;
    }
}
