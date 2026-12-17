<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** DSH fase 2: indicadores con historial de estados, embudo, costos con conversión de moneda y derivados de otros. */
final class ComputeKpiSnapshotsPhase2Test extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $org;

    private string $entity;

    private string $brand;

    private string $customer;

    private string $product;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->makeUser(['admin'], mfa: true));
        $this->org = (string) DB::table('organizations')->value('id');
        $this->entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Emisora Fase2 SAC', 'tax_id' => '20000000001', 'fiscal_address' => 'Av. Prueba 123, Lima'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'ph2', 'name' => 'Ph2', 'portal_domain' => 'portal.ph2.test', 'default_legal_entity_id' => $this->entity])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/v1/admin/customers', ['type' => 'company', 'legal_name' => 'Cliente Fase2 SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand])->assertCreated()->json('data.id');
        $cat = (string) Str::uuid();
        DB::table('product_categories')->insert(['id' => $cat, 'organization_id' => $this->org, 'code' => 'hosting', 'name' => 'Hosting']);
        $this->product = (string) Str::uuid();
        DB::table('products')->insert(['id' => $this->product, 'organization_id' => $this->org, 'code' => 'H1', 'category_id' => $cat, 'name' => 'Hosting 1', 'billing_type' => 'recurring']);
        $this->travelTo(now()->utc()->startOfDay()->addHours(12));
    }

    private function service(string $status = 'active'): string
    {
        $id = (string) Str::uuid();
        DB::table('services')->insert([
            'id' => $id, 'organization_id' => $this->org, 'code' => 'SRV-'.(++$this->seq), 'customer_id' => $this->customer,
            'brand_id' => $this->brand, 'product_id' => $this->product, 'label' => 'svc'.$this->seq,
            'status' => $status, 'activated_at' => $status === 'active' ? now()->subDays(40) : null,
        ]);

        return $id;
    }

    private function history(string $service, ?string $from, string $to, string $source): void
    {
        DB::table('service_status_history')->insert(['organization_id' => $this->org, 'service_id' => $service, 'from_status' => $from, 'to_status' => $to, 'trigger_source' => $source, 'occurred_at' => now()]);
    }

    private function snap(string $code, string $period, ?string $currency = null): ?object
    {
        return DB::table('kpi_snapshots as s')->join('kpi_definitions as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.organization_id', $this->org)->where('d.code', $code)->where('s.period_type', $period)
            ->when($currency, fn ($q) => $q->where('s.currency', $currency))
            ->where('s.period_start', $period === 'day' ? now()->toDateString() : now()->startOfMonth()->toDateString())
            ->first(['s.*']);
    }

    public function test_status_history_kpis(): void
    {
        $lost = $this->service('terminated');
        $this->history($lost, 'active', 'terminated', 'manual');
        $susp = $this->service('suspended');
        $this->history($susp, 'active', 'suspended', 'dunning');
        $back = $this->service('active');
        $this->history($back, 'suspended', 'active', 'payment');

        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-COB-07', 'KPI-COB-08', 'KPI-COM-06', 'KPI-COM-07']]);

        $this->assertSame('1.0000', $this->snap('KPI-COB-07', 'day')->value);
        $this->assertSame('1.0000', $this->snap('KPI-COB-08', 'day')->value);
        // El cliente aún tiene un servicio activo ($back): no cuenta como perdido.
        $this->assertSame('0.0000', $this->snap('KPI-COM-06', 'month')->value);

        // Sin servicio activo restante, el cliente sí se pierde (1 cliente perdido).
        DB::table('service_status_history')->insert(['organization_id' => $this->org, 'service_id' => $back, 'from_status' => 'active', 'to_status' => 'cancelled', 'trigger_source' => 'manual', 'occurred_at' => now()->addMinute()]);
        DB::table('services')->where('id', $back)->update(['status' => 'cancelled']);
        $this->travelTo(now()->addHour());
        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-COM-06', 'KPI-COM-07']]);
        $this->assertSame('1.0000', $this->snap('KPI-COM-06', 'month')->value);
        // Derivado: el abandono usa los activos al inicio del mes; si no había ninguno no hay tasa.
        $churn = $this->snap('KPI-COM-07', 'month');
        $this->assertSame('1.0000', $churn->numerator);
    }

    public function test_pipeline_conversion_from_stage_changes(): void
    {
        $channel = (string) Str::uuid();
        DB::table('lead_channels')->insert(['id' => $channel, 'organization_id' => $this->org, 'code' => 'ph2-ch', 'name' => 'Canal', 'kind' => 'other']);
        $stages = DB::table('pipeline_stages')->where('organization_id', $this->org)->pluck('id', 'outcome');
        $this->assertTrue(isset($stages['won'], $stages['lost']));
        foreach (['won', 'lost', 'lost'] as $i => $outcome) {
            $lead = (string) Str::uuid();
            DB::table('leads')->insert(['id' => $lead, 'organization_id' => $this->org, 'code' => 'L'.$i, 'name' => 'Lead '.$i, 'brand_id' => $this->brand, 'lead_channel_id' => $channel, 'pipeline_stage_id' => $stages[$outcome]]);
            DB::table('lead_stage_changes')->insert(['organization_id' => $this->org, 'lead_id' => $lead, 'to_stage_id' => $stages[$outcome], 'source' => 'board_drag', 'changed_by' => auth()->id()]);
        }

        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-CRM-03']]);

        $row = $this->snap('KPI-CRM-03', 'month');
        $this->assertSame('33.3333', $row->value); // 1 ganado de 3 cerrados
        $this->assertSame('1.0000', $row->numerator);
        $this->assertSame('3.0000', $row->denominator);
    }

    public function test_margin_and_costs_convert_currency(): void
    {
        $service = $this->service();
        $invoice = (string) Str::uuid();
        DB::table('invoices')->insert([
            'id' => $invoice, 'organization_id' => $this->org, 'legal_entity_id' => $this->entity, 'brand_id' => $this->brand, 'customer_id' => $this->customer,
            'type' => 'invoice', 'status' => 'issued', 'series' => 'F001', 'number' => 1, 'currency' => 'PEN',
            'issue_date' => now()->toDateString(), 'issued_at' => now(), 'due_date' => now()->addDays(10)->toDateString(),
            'subtotal_minor' => 10000, 'total_minor' => 10000, 'balance_minor' => 10000,
        ]);
        DB::table('invoice_items')->insert(['organization_id' => $this->org, 'invoice_id' => $invoice, 'kind' => 'service', 'service_id' => $service, 'description' => 'Hosting', 'unit_price_minor' => 10000, 'subtotal_minor' => 10000, 'total_minor' => 10000, 'currency' => 'PEN', 'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString()]);
        // La conversión del costo usa costs.period_month (día 1 del mes) como fecha: el tipo de
        // cambio debe estar fechado en o antes del 1, no a mitad de mes.
        DB::table('exchange_rates')->insert(['organization_id' => $this->org, 'rate_date' => now()->startOfMonth()->toDateString(), 'base_currency' => 'USD', 'quote_currency' => 'PEN', 'rate' => 4]);
        $month = now()->startOfMonth()->toDateString();
        foreach ([[3000, 'PEN'], [100, 'USD']] as [$amount, $cur]) {
            $cost = (string) Str::uuid();
            DB::table('costs')->insert(['id' => $cost, 'organization_id' => $this->org, 'kind' => 'provider_recurring', 'period_month' => $month, 'amount_minor' => $amount, 'cost_currency' => $cur]);
            DB::table('cost_allocations')->insert(['organization_id' => $this->org, 'cost_id' => $cost, 'service_id' => $service, 'amount_minor' => $amount, 'cost_currency' => $cur]);
        }

        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-FIN-07', 'KPI-FIN-09', 'KPI-FIN-10', 'KPI-FIN-03', 'KPI-COM-09']]);

        // Costos: 3000 PEN + 100 USD * 4 = 3400 PEN.
        $this->assertSame(3400, (int) $this->snap('KPI-FIN-10', 'month', 'PEN')->value_minor);
        // Margen: 10000 - 3400 = 6600 (66 %).
        $this->assertSame(6600, (int) $this->snap('KPI-FIN-09', 'month', 'PEN')->value_minor);
        $this->assertSame('66.0000', $this->snap('KPI-FIN-07', 'month', 'PEN')->value);
        // Reconocido del día: 10000 repartido en los días del mes (inclusive).
        $days = now()->daysInMonth;
        $this->assertSame((int) round(10000 / $days), (int) $this->snap('KPI-FIN-03', 'day', 'PEN')->value_minor);
        // LTV sin clientes perdidos (abandono 0): sin valor.
        $this->assertNull($this->snap('KPI-COM-09', 'month', 'PEN')->value_minor);
    }

    public function test_derived_from_other_kpis_arpc_and_growth(): void
    {
        $service = $this->service();
        DB::table('subscriptions')->insert(['organization_id' => $this->org, 'service_id' => $service, 'cycle' => 'monthly', 'price_minor' => 3000, 'currency' => 'PEN', 'next_invoice_date' => now()->addMonth()->toDateString(), 'starts_on' => now()->subMonths(2)->toDateString(), 'status' => 'active']);

        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-COM-01', 'KPI-COM-04', 'KPI-COM-08', 'KPI-COM-03']]);

        // COM-01 (MRR) es de frecuencia diaria: se guarda como snapshot 'day', no 'month'.
        $this->assertSame(3000, (int) $this->snap('KPI-COM-01', 'day', 'PEN')->value_minor);
        // 3000 de MRR entre 1 cliente activo.
        $this->assertSame(3000, (int) $this->snap('KPI-COM-08', 'month', 'PEN')->value_minor);
        // El mes anterior ya tenía la misma suscripción: crecimiento 0 %.
        $this->assertSame('0.0000', $this->snap('KPI-COM-03', 'month', 'PEN')->value);
    }

    public function test_web_and_assignee_dimension(): void
    {
        // El nombre de dominio no puede derivar de $result: 'rate_limited' lleva guion bajo y viola
        // el CHECK de domain_name. Se usan dominios válidos y el resultado va aparte.
        foreach ([['available', 'libre.pe'], ['registered', 'tomado.pe'], ['rate_limited', 'limitado.pe']] as [$result, $domain]) {
            DB::table('whois_lookups')->insert(['organization_id' => $this->org, 'brand_id' => $this->brand, 'visitor_hash' => str_repeat('a', 64), 'query_kind' => 'availability', 'domain_name' => $domain, 'tld' => 'pe', 'result' => $result]);
        }
        $userId = (string) auth()->id();
        foreach ([1, 2] as $n) {
            DB::table('tickets')->insert(['organization_id' => $this->org, 'number' => 'TCK-P2-'.$n, 'channel' => 'email', 'subject' => 'Ayuda '.$n, 'customer_id' => $this->customer, 'assignee_id' => $userId]);
        }

        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-WEB-05', 'KPI-WEB-08', 'KPI-SOP-07', 'KPI-REC-04']]);

        $this->assertSame('2.0000', $this->snap('KPI-WEB-05', 'day')->value);
        $this->assertSame('1.0000', $this->snap('KPI-WEB-08', 'day')->value);
        // Carga por técnico: una fila por responsable (dimensión owner_user_id).
        $load = $this->snap('KPI-SOP-07', 'day');
        $this->assertSame($userId, $load->owner_user_id);
        $this->assertSame('2.0000', $load->value);
    }
}
