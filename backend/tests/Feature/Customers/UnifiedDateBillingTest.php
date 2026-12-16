<?php

declare(strict_types=1);

namespace Tests\Feature\Customers;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Historia 520 — Tramo 1: modo de facturación fecha única en el cliente (RN-BIL-066).
 * El modo unified_date exige mes (1-12) y día (1-28); volver a otro modo no borra el ancla.
 */
final class UnifiedDateBillingTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;
    private string $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Fecha SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-u', 'name' => 'Marca U', 'portal_domain' => 'portal.marca-u.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    /** @param array<string,mixed> $extra */
    private function createCustomer(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/admin/customers', $extra + [
            'type' => 'company', 'legal_name' => 'Cliente Fecha SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand,
        ]);
    }

    public function test_unified_date_requires_month_and_day(): void
    {
        $this->createCustomer(['invoice_consolidation' => 'unified_date'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['billing_anchor_month', 'billing_anchor_day']);
    }

    public function test_unified_date_rejects_day_29(): void
    {
        $this->createCustomer(['invoice_consolidation' => 'unified_date', 'billing_anchor_month' => 2, 'billing_anchor_day' => 29])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['billing_anchor_day']);
    }

    public function test_unified_date_accepts_valid_anchor(): void
    {
        $data = $this->createCustomer(['invoice_consolidation' => 'unified_date', 'billing_anchor_month' => 3, 'billing_anchor_day' => 15])
            ->assertCreated()->json('data');

        $this->assertSame('unified_date', $data['invoice_consolidation']);
        $this->assertSame(3, $data['billing_anchor_month']);
        $this->assertSame(15, $data['billing_anchor_day']);
        $this->assertDatabaseHas('customers', ['id' => $data['id'], 'invoice_consolidation' => 'unified_date', 'billing_anchor_month' => 3, 'billing_anchor_day' => 15]);
    }

    public function test_switching_back_to_consolidated_keeps_the_anchor(): void
    {
        $customer = $this->createCustomer(['invoice_consolidation' => 'unified_date', 'billing_anchor_month' => 3, 'billing_anchor_day' => 15])
            ->assertCreated()->json('data');

        // Volver a otro modo no mueve fechas (RN-BIL-069): el ancla se conserva.
        $this->patchJson("/api/v1/admin/customers/{$customer['id']}", ['version' => $customer['version'], 'invoice_consolidation' => 'consolidated'])
            ->assertOk()->assertJsonPath('data.invoice_consolidation', 'consolidated');

        $this->assertDatabaseHas('customers', ['id' => $customer['id'], 'invoice_consolidation' => 'consolidated', 'billing_anchor_month' => 3, 'billing_anchor_day' => 15]);
    }

    public function test_default_customer_has_no_anchor(): void
    {
        $data = $this->createCustomer([])->assertCreated()->json('data');
        $this->assertSame('consolidated', $data['invoice_consolidation']);
        $this->assertNull($data['billing_anchor_month']);
        $this->assertNull($data['billing_anchor_day']);
        $this->assertDatabaseHas('customers', ['id' => $data['id'], 'billing_anchor_month' => null, 'billing_anchor_day' => null]);
    }
}
