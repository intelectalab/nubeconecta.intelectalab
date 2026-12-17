<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/** Factura o boleta manual (P-BIL-04): líneas libres, sin pedido ni documento relacionado. */
final class ManualInvoiceTest extends SalesFlowTestCase
{
    /** @return array<string, mixed> */
    private function body(array $over = []): array
    {
        return $over + [
            'customer_id' => $this->rucCustomer, 'brand_id' => $this->brand, 'type' => 'invoice', 'currency' => 'PEN',
            'tax_treatment' => 'taxed', 'issue' => true,
            'items' => [['description' => 'Consultoría', 'quantity' => 2, 'unit_price_minor' => 5000], ['description' => 'Soporte', 'unit_price_minor' => 1500]],
        ];
    }

    public function test_manual_invoice_takes_next_series_number_and_is_issued_with_correct_totals(): void
    {
        Event::fake([InvoiceIssued::class]);
        $headers = $this->key();
        $inv = $this->postJson('/api/v1/admin/invoices', $this->body(), $headers)->assertCreated()->json('data');

        // 2 × 50,00 + 15,00 = 115,00; IGV 18 % = 20,70.
        $this->assertSame(['invoice', 'F001-00000001', 'issued', 'pending', 11500, 2070, 13570, 13570, null],
            [$inv['type'], $inv['number'], $inv['status'], $inv['fiscal_status'], $inv['subtotal_minor'], $inv['tax_minor'], $inv['total_minor'], $inv['balance_minor'], $inv['references_invoice_id'] ?? null]);
        $this->assertCount(2, $inv['items']);
        $this->assertSame('manual', DB::table('invoices')->where('id', $inv['id'])->value('custom') ? json_decode((string) DB::table('invoices')->where('id', $inv['id'])->value('custom'), true)['origin'] : null);

        // Siguiente factura manual: número 2; la misma clave no consume otro.
        $again = $this->postJson('/api/v1/admin/invoices', $this->body(), $headers)->assertCreated()->json('data');
        $this->assertSame($inv['id'], $again['id']);
        $second = $this->postJson('/api/v1/admin/invoices', $this->body(), $this->key())->assertCreated()->json('data');
        $this->assertSame('F001-00000002', $second['number']);

        $this->assertTrue(DB::table('audit_events')->where('entity_id', $inv['id'])->where('action', 'invoice.manual_created')->exists());
        $this->assertTrue(DB::table('audit_events')->where('entity_id', $inv['id'])->where('action', 'invoice.issued')->exists());
        Event::assertDispatched(InvoiceIssued::class, fn (InvoiceIssued $e) => $e->invoiceId === $inv['id']);
    }

    public function test_without_issue_flag_it_stays_draft_and_export_has_no_tax(): void
    {
        $inv = $this->postJson('/api/v1/admin/invoices', $this->body(['issue' => false, 'tax_treatment' => 'export', 'currency' => 'USD', 'type' => 'receipt']), $this->key())
            ->assertCreated()->json('data');
        $this->assertSame(['receipt', 'draft', 0, 'USD', 11500], [$inv['type'], $inv['status'], $inv['tax_minor'], $inv['currency'], $inv['total_minor']]);
        $this->assertNull($inv['number']);
        $this->assertSame(0, DB::table('invoices')->where('type', 'receipt')->whereNotNull('number')->count());
    }

    public function test_validation_rejects_missing_customer_bad_currency_and_cross_org_customer(): void
    {
        $this->postJson('/api/v1/admin/invoices', array_diff_key($this->body(), ['customer_id' => 1]), $this->key())->assertStatus(422);
        $this->postJson('/api/v1/admin/invoices', $this->body(['currency' => 'EUR']), $this->key())->assertStatus(422);
        $this->postJson('/api/v1/admin/invoices', $this->body(['items' => []]), $this->key())->assertStatus(422);
        $this->postJson('/api/v1/admin/invoices', $this->body(['customer_id' => (string) Str::uuid()]), $this->key())->assertStatus(422);
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_issue_without_active_series_rolls_back_the_draft(): void
    {
        DB::table('document_series')->where('document_type', 'invoice')->update(['is_active' => false]);
        $this->postJson('/api/v1/admin/invoices', $this->body(), $this->key())->assertStatus(409);
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_requires_create_permission_and_issue_permission_for_issue_flag(): void
    {
        $org = (string) DB::table('organizations')->value('id');
        $role = Role::create(['organization_id' => $org, 'code' => 'solo-crea-fact', 'name' => 'Solo crea', 'audience' => 'staff', 'is_system' => false]);
        $role->syncPermissionIds([(string) Permission::query()->where('code', 'billing.invoice.view')->value('id')]);
        $this->actAs($this->makeUser(['solo-crea-fact'], mfa: true));
        $this->postJson('/api/v1/admin/invoices', $this->body(['issue' => false]), $this->key())->assertForbidden();

        $role->syncPermissionIds([
            (string) Permission::query()->where('code', 'billing.invoice.view')->value('id'),
            (string) Permission::query()->where('code', 'billing.invoice.create')->value('id'),
        ]);
        $this->actAs($this->makeUser(['solo-crea-fact'], mfa: true));
        $this->postJson('/api/v1/admin/invoices', $this->body(['issue' => true]), $this->key())->assertForbidden();
        $this->postJson('/api/v1/admin/invoices', $this->body(['issue' => false]), $this->key())->assertCreated();
    }

    public function test_manual_invoices_are_isolated_by_organization(): void
    {
        $inv = $this->postJson('/api/v1/admin/invoices', $this->body(), $this->key())->assertCreated()->json('data');
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra organización manual', 'slug' => 'otra-manual']);
        app(CurrentOrganization::class)->set($other);
        $this->assertNull(Invoice::query()->find($inv['id']));
    }
}
