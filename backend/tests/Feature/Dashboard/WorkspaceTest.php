<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Buscador global real, «Pendiente hoy» y escritorio por persona. */
final class WorkspaceTest extends SalesFlowTestCase
{
    private function as(string $role): void
    {
        $this->actAs($this->makeUser([$role], mfa: true));
    }

    private function types(string $q): array
    {
        return array_values(array_unique(array_column($this->getJson('/api/v1/admin/search?q='.urlencode($q))->assertOk()->json('data'), 'type')));
    }

    public function test_search_finds_real_data_only_of_what_each_role_can_see(): void
    {
        $order = $this->approvedOrder();
        $invoice = $this->getJson("/api/v1/admin/invoices?filter[order_id]={$order['id']}")->json('data.0.id');
        $this->postJson("/api/v1/admin/invoices/{$invoice}/issue", [], $this->key())->assertOk();
        $org = DB::table('organizations')->value('id');
        DB::table('customers')->where('id', $this->rucCustomer)->update(['legal_name' => 'Zapatería Quilla SAC', 'trade_name' => null]);
        DB::table('domains')->insert(['id' => Str::uuid(), 'organization_id' => $org, 'name' => 'quilla.pe', 'tld' => 'pe', 'holder' => 'customer', 'customer_id' => $this->rucCustomer, 'status' => 'active']);

        $hit = $this->getJson('/api/v1/admin/search?q=quilla')->assertOk()->json('data');
        $this->assertContains(['type' => 'customer', 'id' => $this->rucCustomer, 'title' => 'Zapatería Quilla SAC'], array_map(fn ($h) => array_intersect_key($h, ['type' => 1, 'id' => 1, 'title' => 1]), $hit));
        $this->assertEqualsCanonicalizing(['customer', 'domain', 'invoice'], $this->types('quilla'));
        $this->assertSame(['invoice'], $this->types('F001-1'));
        $this->assertSame([], $this->types('100%_nada'));
        $this->assertProblem($this->getJson('/api/v1/admin/search?q=a'), 422, 'validation_failed');

        $this->as('support');
        $this->assertEqualsCanonicalizing(['customer', 'domain'], $this->types('quilla'), 'Soporte no ve facturas');
        $this->as('external_accountant');
        $this->assertSame(['invoice'], $this->types('quilla'), 'el contador solo ve comprobantes');

        // Otra organización no aparece.
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra', 'slug' => 'otra-ws']);
        DB::table('domains')->insert(['id' => Str::uuid(), 'organization_id' => $other, 'name' => 'quilla-ajena.pe', 'tld' => 'pe', 'holder' => 'company', 'status' => 'active']);
        $this->as('support');
        $this->assertSame([], $this->types('ajena'));
    }

    public function test_pending_work_only_lists_what_the_person_can_resolve(): void
    {
        $queue = fn (): array => $this->getJson('/api/v1/auth/me/work-queue')->assertOk()->json('data');
        $this->as('sales');
        $sales = $queue();
        $this->assertArrayHasKey('leads_followup_due', $sales);
        $this->assertArrayNotHasKey('payments_to_validate', $sales, 'Ventas no valida pagos');
        $this->assertArrayNotHasKey('invoices_overdue', $sales);
        $this->as('finance');
        $finance = $queue();
        foreach (['payments_to_validate', 'invoices_overdue', 'einvoices_rejected'] as $key) {
            $this->assertArrayHasKey($key, $finance);
        }
        $this->assertArrayNotHasKey('alerts_open', $finance);
        $this->as('support');
        $this->assertEqualsCanonicalizing(['tickets_overdue', 'tickets_unassigned', 'alerts_open'], array_keys(array_intersect_key($queue(), ['tickets_overdue' => 1, 'tickets_unassigned' => 1, 'alerts_open' => 1, 'payments_to_validate' => 1])));
        $this->as('external_accountant');
        $this->assertSame(['invoices_issued_month', 'einvoices_accepted_month'], array_values(array_diff(array_keys($queue()), ['invoices_overdue'])));
    }

    public function test_workspace_is_personal_and_validated(): void
    {
        $this->as('sales');
        $this->getJson('/api/v1/auth/me/workspace')->assertOk()->assertJsonPath('data.desk', null)->assertJsonPath('data.defaults.sales.0', 'crm');
        $this->putJson('/api/v1/auth/me/workspace', ['desk' => 'sales', 'pins' => ['tickets', 'crm']])->assertOk()->assertJsonPath('data.pins.sales', ['tickets', 'crm'])->assertJsonPath('data.desk', 'sales');
        $this->putJson('/api/v1/auth/me/workspace', ['desk' => 'sales', 'pins' => []])->assertOk()->assertJsonPath('data.pins.sales', []);
        $this->putJson('/api/v1/auth/me/workspace', ['desk' => 'sales', 'pins' => null])->assertOk()->assertJsonMissingPath('data.pins.sales');
        $this->assertProblem($this->putJson('/api/v1/auth/me/workspace', ['desk' => '../x', 'pins' => ['<b>']]), 422, 'validation_failed');
        $this->putJson('/api/v1/auth/me/workspace', ['desk' => 'sales', 'pins' => ['crm']])->assertOk();
        $this->as('support');
        $this->getJson('/api/v1/auth/me/workspace')->assertOk()->assertJsonMissingPath('data.pins.sales');
    }
}
