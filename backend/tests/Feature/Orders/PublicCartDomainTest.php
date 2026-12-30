<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Identity\Models\Organization;
use App\Modules\Providers\Models\Provider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Dominio dentro del carrito (M-ORD, Tramo 2, historia 347). Cubre registrar (con consulta
 * real al registrador, RN-ORD-020), que el dominio cuelga del hosting (quitar el hosting lo
 * quita), y usar un dominio propio sin cargo. El código EPP de un traslado no se guarda en el
 * carrito: se pide al pagar (Tramo 3).
 */
final class PublicCartDomainTest extends IdentityTestCase
{
    private string $org;

    private string $product;

    private string $plan;

    private string $registryStatus = 'available';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'https://tienda-publica.test', 'Accept' => 'application/json']);

        $this->org = (string) Organization::query()->value('id');
        DB::table('tax_rates')->insert([
            'organization_id' => $this->org, 'code' => 'igv', 'name' => 'IGV',
            'rate_percent' => '18.0000', 'effective_from' => '2011-03-01',
        ]);
        $brandId = $this->seedBrand();
        [$this->product, $this->plan] = $this->seedHostingPlan($brandId);

        $registrar = (string) Provider::query()->create(['code' => 'SIM', 'name' => 'Registrador simulado', 'type' => 'registrar'])->id;
        DB::table('domain_extensions')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'tld' => 'com',
            'default_registrar_id' => $registrar, 'sellable_online' => true, 'is_active' => true, 'allows_transfer_in' => true,
        ]);
        foreach (['register' => 5000, 'transfer' => 4000, 'renew' => 6000] as $op => $price) {
            DB::table('domain_tld_prices')->insert([
                'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'tld' => 'com', 'provider_id' => $registrar,
                'operation' => $op, 'years' => 1, 'cost_minor' => 1000, 'cost_currency' => 'USD',
                'price_minor' => $price, 'currency' => 'PEN', 'effective_from' => now()->subMonth()->toDateString(),
            ]);
        }
        $this->setSetting('orders.online.domain_purchase_enabled', true);

        // Registrador simulado controlable por $this->registryStatus (el real hace RDAP/WHOIS por red).
        $test = $this;
        $this->app->instance(DomainLookup::class, new class($test) implements DomainLookup
        {
            public function __construct(private readonly PublicCartDomainTest $test) {}

            public function lookup(string $label, string $tld): array
            {
                return ['status' => $this->test->registry(), 'whois' => null, 'protocol' => 'rdap'];
            }
        });
    }

    public function registry(): string
    {
        return $this->registryStatus;
    }

    public function test_register_adds_a_domain_linked_to_the_hosting(): void
    {
        $token = $this->newCartWithHosting($hostingId);

        $this->postJson("/api/v1/public/carts/{$token}/items", [
            'domain_name' => 'miempresa.com', 'domain_action' => 'register', 'years' => 1, 'parent_item_id' => $hostingId,
        ])->assertCreated()
            ->assertJsonPath('data.total.amount_minor', 17700)   // (10000 hosting + 5000 dominio) + IGV 2700
            ->assertJsonCount(2, 'data.items');

        $cart = $this->getJson("/api/v1/public/carts/{$token}")->assertOk();
        $domain = collect($cart->json('data.items'))->firstWhere('domain_action', 'register');
        $this->assertSame('miempresa.com', $domain['domain_name']);
        $this->assertSame($hostingId, $domain['parent_item_id']);
        $this->assertSame(5000, $domain['unit_price']['amount_minor']);
    }

    public function test_a_registrar_that_cannot_confirm_does_not_allow_registering(): void
    {
        $this->registryStatus = 'unknown';   // el registrador no respondió con claridad (RN-ORD-020)
        $token = $this->newCartWithHosting($hostingId);

        $this->postJson("/api/v1/public/carts/{$token}/items", [
            'domain_name' => 'miempresa.com', 'domain_action' => 'register', 'parent_item_id' => $hostingId,
        ])->assertStatus(422);

        $this->getJson("/api/v1/public/carts/{$token}")->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_removing_the_hosting_removes_its_domain(): void
    {
        $token = $this->newCartWithHosting($hostingId);
        $this->postJson("/api/v1/public/carts/{$token}/items", [
            'domain_name' => 'miempresa.com', 'domain_action' => 'register', 'parent_item_id' => $hostingId,
        ])->assertCreated()->assertJsonCount(2, 'data.items');

        $this->deleteJson("/api/v1/public/carts/{$token}/items/{$hostingId}")
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.total.amount_minor', 0);
    }

    public function test_an_existing_domain_is_free_and_not_checked(): void
    {
        $this->registryStatus = 'registered';   // da igual: 'existing' no consulta al registrador
        $token = $this->newCartWithHosting($hostingId);

        $res = $this->postJson("/api/v1/public/carts/{$token}/items", [
            'domain_name' => 'yatengo.com', 'domain_action' => 'existing', 'parent_item_id' => $hostingId,
        ])->assertCreated()->assertJsonPath('data.total.amount_minor', 11800);  // igual que solo el hosting
        $domain = collect($res->json('data.items'))->firstWhere('domain_action', 'existing');
        $this->assertSame(0, $domain['unit_price']['amount_minor']);
    }

    /** Crea un carrito con un hosting y devuelve el token; deja el id del hosting en $hostingId. */
    private function newCartWithHosting(?string &$hostingId): string
    {
        $token = $this->postJson('/api/v1/public/carts', ['brand' => 'brand-a', 'currency' => 'PEN'])->json('token');
        $add = $this->postJson("/api/v1/public/carts/{$token}/items", ['product_id' => $this->product, 'plan_id' => $this->plan])->assertCreated();
        $hostingId = $add->json('data.items.0.id');

        return $token;
    }

    private function seedBrand(): string
    {
        $legalEntityId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $legalEntityId, 'organization_id' => $this->org, 'legal_name' => 'Emisora', 'tax_id' => '20'.random_int(100000000, 999999999),
        ]);
        $brandId = (string) Str::uuid();
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $this->org, 'code' => 'brand-a',
            'name' => 'Marca A', 'status' => 'active', 'default_legal_entity_id' => $legalEntityId,
        ]);

        return $brandId;
    }

    /** @return array{0: string, 1: string} [product_id, plan_id] */
    private function seedHostingPlan(string $brandId): array
    {
        $categoryId = (string) Str::uuid();
        DB::table('product_categories')->insert([
            'id' => $categoryId, 'organization_id' => $this->org, 'code' => 'cat-host', 'name' => 'Hosting', 'kind' => 'shared_hosting',
        ]);
        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId, 'organization_id' => $this->org, 'code' => 'HOSTA', 'category_id' => $categoryId,
            'brand_id' => $brandId, 'name' => 'Hosting', 'billing_type' => 'recurring', 'is_active' => true, 'sellable_online' => true,
        ]);
        DB::table('product_listings')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'product_id' => $productId, 'brand_id' => $brandId,
            'display_name' => json_encode(['es' => 'Hosting']), 'sellable_online' => true,
        ]);
        $planId = (string) Str::uuid();
        DB::table('plans')->insert([
            'id' => $planId, 'organization_id' => $this->org, 'product_id' => $productId,
            'code' => 'hosta-m', 'name' => 'Mensual', 'cycle' => 'monthly', 'is_active' => true,
        ]);
        DB::table('plan_prices')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org, 'plan_id' => $planId,
            'currency' => 'PEN', 'price_minor' => 10000, 'setup_fee_minor' => 0, 'effective_from' => now()->subDay()->toDateString(),
        ]);

        return [$productId, $planId];
    }
}
