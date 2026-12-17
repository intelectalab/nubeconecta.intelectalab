<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Modules\Dashboard\Jobs\ComputeKpiSnapshots;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Job ComputeKpiSnapshots: valores exactos (conteo, dinero, razón), idempotencia y aislamiento por organización. */
final class ComputeKpiSnapshotsTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $org;

    private string $entity;

    private string $brand;

    private string $customer;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->makeUser(['admin'], mfa: true));
        $this->org = (string) DB::table('organizations')->value('id');
        $this->entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Emisora Snap SAC', 'tax_id' => '20000000001', 'fiscal_address' => 'Av. Prueba 123, Lima'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'snp', 'name' => 'Snp', 'portal_domain' => 'portal.snp.test', 'default_legal_entity_id' => $this->entity])->assertCreated()->json('data.id');
        $this->customer = $this->postJson('/api/v1/admin/customers', ['type' => 'company', 'legal_name' => 'Cliente Snap SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970', 'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $this->brand])->assertCreated()->json('data.id');
        $this->travelTo(now()->utc()->startOfDay()->addHours(12));
    }

    private function invoice(string $status, string $dueDate, int $total, int $balance): void
    {
        $n = ++$this->seq;
        DB::table('invoices')->insert([
            'organization_id' => $this->org, 'legal_entity_id' => $this->entity, 'brand_id' => $this->brand, 'customer_id' => $this->customer,
            'type' => 'invoice', 'status' => $status, 'series' => 'F001', 'number' => $n, 'currency' => 'PEN',
            'issue_date' => now()->toDateString(), 'issued_at' => now(), 'due_date' => $dueDate,
            'subtotal_minor' => $total, 'total_minor' => $total, 'balance_minor' => $balance,
        ]);
    }

    private function seedInvoices(): void
    {
        $this->invoice('issued', now()->addDays(10)->toDateString(), 1000, 1000);
        $this->invoice('overdue', now()->subDays(3)->toDateString(), 500, 500);
    }

    /** @return object|null */
    private function snapshot(string $orgId, string $code, string $periodType, ?string $currency = null)
    {
        return DB::table('kpi_snapshots as s')->join('kpi_definitions as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.organization_id', $orgId)->where('d.code', $code)->where('s.period_type', $periodType)
            ->when($currency, fn ($q) => $q->where('s.currency', $currency))
            ->where('s.period_start', $periodType === 'day' ? now()->toDateString() : now()->startOfMonth()->toDateString())
            ->first(['s.*']);
    }

    public function test_job_writes_expected_values(): void
    {
        $this->seedInvoices();
        $this->assertSame(0, DB::table('kpi_snapshots')->count());

        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-COB-02', 'KPI-FIN-01', 'KPI-FIN-06', 'KPI-COM-01', 'KPI-COM-02']]);

        // Conteo: una factura vencida.
        $count = $this->snapshot($this->org, 'KPI-COB-02', 'day');
        $this->assertSame('1.0000', $count->value);
        $this->assertNull($count->value_minor);

        // Dinero en unidades menores: facturado del día (1000 + 500) en PEN.
        $money = $this->snapshot($this->org, 'KPI-FIN-01', 'day', 'PEN');
        $this->assertSame(1500, (int) $money->value_minor);
        $this->assertNull($money->value);

        // Razón: saldo vencido 500 sobre saldo abierto 1500 = 33.3333 %, con numerador y denominador.
        $ratio = $this->snapshot($this->org, 'KPI-FIN-06', 'day', 'PEN');
        $this->assertSame('33.3333', $ratio->value);
        $this->assertSame('500.0000', $ratio->numerator);
        $this->assertSame('1500.0000', $ratio->denominator);

        // Dinero sin movimiento: 0 en la moneda de consolidación; el derivado ARR = MRR * 12.
        $this->assertSame(0, (int) $this->snapshot($this->org, 'KPI-COM-01', 'day', 'PEN')->value_minor);
        $this->assertSame(0, (int) $this->snapshot($this->org, 'KPI-COM-02', 'day', 'PEN')->value_minor);
    }

    public function test_recompute_is_idempotent(): void
    {
        $this->seedInvoices();
        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-FIN-01', 'KPI-COB-02']]);
        $first = DB::table('kpi_snapshots')->count();
        $this->assertGreaterThan(0, $first);

        // Cambia el dato y recalcula: misma cantidad de filas, valor actualizado, versión incrementada.
        $this->invoice('overdue', now()->subDays(1)->toDateString(), 200, 200);
        Artisan::call('dashboard:compute-kpis', ['--code' => ['KPI-FIN-01', 'KPI-COB-02']]);

        $this->assertSame($first, DB::table('kpi_snapshots')->count());
        $this->assertSame(1700, (int) $this->snapshot($this->org, 'KPI-FIN-01', 'day', 'PEN')->value_minor);
        $row = $this->snapshot($this->org, 'KPI-COB-02', 'day');
        $this->assertSame('2.0000', $row->value);
        $this->assertSame(2, (int) $row->version);
    }

    public function test_organizations_are_isolated(): void
    {
        $this->seedInvoices();
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Otra Org', 'slug' => 'otra-org-snap']);

        $results = (new ComputeKpiSnapshots(force: true, codes: ['KPI-COB-02', 'KPI-FIN-01']))->handle(app(CurrentOrganization::class), app(\App\Modules\Dashboard\Services\KpiCatalog::class));
        $this->assertArrayHasKey($other, $results);

        $this->assertSame(1500, (int) $this->snapshot($this->org, 'KPI-FIN-01', 'day', 'PEN')->value_minor);
        $this->assertSame(0, (int) $this->snapshot($other, 'KPI-FIN-01', 'day', 'PEN')->value_minor);
        $this->assertSame('0.0000', $this->snapshot($other, 'KPI-COB-02', 'day')->value);
        // Ninguna fila cruza organizaciones: cada snapshot apunta a una definición de su propia organización.
        $this->assertSame(0, DB::table('kpi_snapshots as s')->join('kpi_definitions as d', 'd.id', '=', 's.kpi_definition_id')
            ->whereColumn('s.organization_id', '<>', 'd.organization_id')->count());
    }
}
