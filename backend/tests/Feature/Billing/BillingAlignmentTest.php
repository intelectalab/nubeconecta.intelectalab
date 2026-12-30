<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Historia 520 — Tramo 2: alineación a la fecha única (RN-BIL-067).
 * Precio anual 365,00 (36500 minor) → 100 minor/día, para tramos exactos.
 */
final class BillingAlignmentTest extends SalesFlowTestCase
{
    private string $annual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->annual = $this->postJson('/api/v1/admin/plans', ['product_id' => $this->hostingProduct, 'code' => 'host-a', 'name' => 'Anual', 'cycle' => 'annual'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/plan-prices', ['plan_id' => $this->annual, 'currency' => 'PEN', 'price_minor' => 36500, 'effective_from' => now()->subDay()->toDateString()])->assertCreated();
    }

    /** Servicio anual activo del cliente RUC con fecha comercial fijada al escenario. */
    private function annualService(string $dueDate): string
    {
        $order = $this->postJson('/api/v1/admin/orders', ['customer_id' => $this->rucCustomer, 'items' => [['plan_id' => $this->annual, 'quantity' => 1]]], $this->key())->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/orders/{$order['id']}/approve", [], $this->key())->assertOk();
        // Selección determinista por el pedido recién creado: dos servicios del mismo
        // cliente/plan pueden compartir created_at (resolución sub-segundo) y entonces
        // orderByDesc('created_at') empata y puede devolver el servicio anterior ya activo.
        $serviceId = DB::table('services')->where('customer_id', $this->rucCustomer)->whereRaw("custom->'order'->>'order_id' = ?", [$order['id']])->value('id');
        $this->postJson("/api/v1/admin/services/{$serviceId}/activate", [], $this->key())->assertOk();
        DB::table('services')->where('id', $serviceId)->update(['commercial_due_date' => $dueDate]);
        DB::table('subscriptions')->where('service_id', $serviceId)->update(['next_invoice_date' => $dueDate]);

        return (string) $serviceId;
    }

    /** Pone al cliente RUC en fecha única 15 de marzo. */
    private function setUnifiedMarch15(): void
    {
        $this->setUnified(3, 15);
    }

    private function setUnified(int $month, int $day): void
    {
        $c = $this->getJson("/api/v1/admin/customers/{$this->rucCustomer}")->assertOk()->json('data');
        $this->patchJson("/api/v1/admin/customers/{$this->rucCustomer}", ['version' => $c['version'], 'invoice_consolidation' => 'unified_date', 'billing_anchor_month' => $month, 'billing_anchor_day' => $day])->assertOk();
    }

    /** Ordena y aprueba un servicio anual (sin activar ni sobrescribir fechas). */
    private function orderAnnual(): string
    {
        $order = $this->postJson('/api/v1/admin/orders', ['customer_id' => $this->rucCustomer, 'items' => [['plan_id' => $this->annual, 'quantity' => 1]]], $this->key())->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/orders/{$order['id']}/approve", [], $this->key())->assertOk();

        // Determinista por el pedido (ver annualService): evita el empate de created_at.
        return (string) DB::table('services')->where('customer_id', $this->rucCustomer)->whereRaw("custom->'order'->>'order_id' = ?", [$order['id']])->value('id');
    }

    /** Línea recurrente de la factura inicial del pedido para ese servicio. */
    private function orderRecurringLine(string $serviceId): object
    {
        $invId = DB::table('invoices')->where('customer_id', $this->rucCustomer)->whereRaw("custom->>'origin' = 'order'")->orderByDesc('created_at')->value('id');

        return DB::table('invoice_items')->where('invoice_id', $invId)->where('service_id', $serviceId)->where('kind', 'service')->first();
    }

    public function test_new_service_prorates_to_unified_date(): void
    {
        // Fecha única a 150 días (>= min 30): primera factura prorrateada hasta la fecha única.
        // El ancla admite día 1..28 (RN: debe existir en todos los meses); si +150 días
        // cae en 29/30/31, usa el 28 de ese mes para no depender de la fecha de ejecución.
        $target = now()->addDays(150);
        if ((int) $target->day > 28) {
            $target = $target->copy()->day(28);
        }
        $this->setUnified((int) $target->month, (int) $target->day);
        $serviceId = $this->orderAnnual();
        $anchor = $target->toDateString();

        $this->assertSame($anchor, DB::table('services')->where('id', $serviceId)->value('commercial_due_date'));
        $line = $this->orderRecurringLine($serviceId);
        $this->assertSame($anchor, $line->period_end);
        $this->assertLessThan(36500, (int) $line->subtotal_minor); // por debajo del año completo
    }

    public function test_new_service_close_to_anchor_adds_full_year(): void
    {
        // Fecha única a 10 días (< min 30): la primera factura cubre además el ciclo siguiente completo.
        $target = now()->addDays(10);
        if ((int) $target->day > 28) {
            $target = $target->copy()->day(28);
        }
        $this->setUnified((int) $target->month, (int) $target->day);
        $serviceId = $this->orderAnnual();
        $anchorNextYear = \App\Modules\Services\Support\Cycle::add($target->toDateString(), 'annual');

        $this->assertSame($anchorNextYear, DB::table('services')->where('id', $serviceId)->value('commercial_due_date'));
        $line = $this->orderRecurringLine($serviceId);
        $this->assertSame($anchorNextYear, $line->period_end);
        $this->assertGreaterThan(36500, (int) $line->subtotal_minor); // año completo + tramo
    }

    public function test_requires_unified_date_mode(): void
    {
        // El cliente RUC arranca en consolidated por defecto.
        $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment/preview", [])
            ->assertStatus(422)->assertJsonValidationErrors(['invoice_consolidation']);
    }

    public function test_preview_computes_prorated_gap(): void
    {
        $this->annualService('2026-08-10');
        $this->setUnifiedMarch15();

        $data = $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment/preview", [])
            ->assertOk()->json('data');

        $this->assertNull($data['invoice_id']);
        $this->assertTrue($data['charged']);
        $this->assertCount(1, $data['lines']);
        $line = $data['lines'][0];
        $this->assertSame('2026-08-10', $line['current_due_date']);
        $this->assertSame('2027-03-15', $line['new_due_date']);
        $this->assertSame(217, $line['days']);
        $this->assertSame(21700, $line['amount']['amount_minor']); // 217 días × 100/día
        $this->assertSame('PEN', $line['amount']['currency']);
        $this->assertSame(21700, $data['total']['amount_minor']);
    }

    public function test_align_matches_preview_moves_dates_and_is_idempotent(): void
    {
        $serviceId = $this->annualService('2026-08-10');
        $this->setUnifiedMarch15();

        $preview = $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment/preview", [])->assertOk()->json('data');

        $key = $this->key();
        $aligned = $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment", [], $key)->assertStatus(201)->json('data');

        $this->assertSame($preview['total']['amount_minor'], $aligned['total']['amount_minor']);
        $this->assertNotNull($aligned['invoice_id']);

        // Las fechas se movieron a la fecha única.
        $this->assertSame('2027-03-15', DB::table('services')->where('id', $serviceId)->value('commercial_due_date'));
        $this->assertSame('2027-03-15', (string) DB::table('subscriptions')->where('service_id', $serviceId)->value('next_invoice_date'));
        // La factura de ajuste tiene la línea prorrateada.
        $this->assertSame(1, (int) DB::table('invoices')->where('id', $aligned['invoice_id'])->whereRaw("custom->>'origin' = 'alignment'")->count());

        // Reintento con la misma Idempotency-Key: no crea una segunda factura.
        $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment", [], $key)->assertStatus(201);
        $this->assertSame(1, (int) DB::table('invoices')->whereRaw("custom->>'origin' = 'alignment'")->where('customer_id', $this->rucCustomer)->count());
    }

    public function test_charge_alignment_false_moves_dates_without_invoice(): void
    {
        $serviceId = $this->annualService('2026-08-10');
        $this->setUnifiedMarch15();
        $org = DB::table('organizations')->value('id');
        DB::table('settings')->updateOrInsert(
            ['organization_id' => $org, 'key' => 'billing.unified_date.charge_alignment', 'scope_type' => 'global', 'scope_id' => null],
            ['id' => (string) \Illuminate\Support\Str::uuid(), 'value' => json_encode(false), 'version' => 1, 'created_at' => now(), 'updated_at' => now()],
        );

        $data = $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment", [], $this->key())->assertStatus(201)->json('data');

        $this->assertFalse($data['charged']);
        $this->assertNull($data['invoice_id']);
        $this->assertSame(21700, $data['total']['amount_minor']); // el tramo se informa aunque no se cobre
        $this->assertSame('2027-03-15', DB::table('services')->where('id', $serviceId)->value('commercial_due_date'));
    }

    public function test_unified_renewal_groups_eligible_subscriptions_into_one_invoice(): void
    {
        $today = now()->toDateString();
        $s1 = $this->annualService($today);
        $s2 = $this->annualService($today);
        // Mensual del mismo cliente: ciclo no elegible → factura propia, no agrupada.
        $order = $this->postJson('/api/v1/admin/orders', ['customer_id' => $this->rucCustomer, 'items' => [['plan_id' => $this->monthly, 'quantity' => 1]]], $this->key())->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/orders/{$order['id']}/approve", [], $this->key())->assertOk();
        $monthlyId = DB::table('services')->where('customer_id', $this->rucCustomer)->where('plan_id', $this->monthly)->value('id');
        $this->postJson("/api/v1/admin/services/{$monthlyId}/activate", [], $this->key())->assertOk();
        DB::table('subscriptions')->where('service_id', $monthlyId)->update(['next_invoice_date' => $today]);

        $this->setUnifiedMarch15();
        app()->call([new \App\Modules\Billing\Jobs\GenerateRenewalInvoices, 'handle']);

        // Una sola factura agrupada para los dos anuales.
        $grouped = DB::table('invoices')->whereRaw("custom->>'origin' = 'renewal_unified'")->where('customer_id', $this->rucCustomer)->get();
        $this->assertCount(1, $grouped);
        $this->assertSame(2, (int) DB::table('invoice_items')->where('invoice_id', $grouped->first()->id)->count());
        // Cada anual avanzó un año.
        $this->assertSame(\App\Modules\Services\Support\Cycle::add($today, 'annual'), (string) DB::table('subscriptions')->where('service_id', $s1)->value('next_invoice_date'));
        $this->assertSame(\App\Modules\Services\Support\Cycle::add($today, 'annual'), (string) DB::table('subscriptions')->where('service_id', $s2)->value('next_invoice_date'));
        // El mensual se facturó aparte (no agrupado).
        $this->assertSame(1, (int) DB::table('invoices')->whereRaw("custom->>'origin' = 'renewal'")->where('customer_id', $this->rucCustomer)->count());
    }

    public function test_excludes_ineligible_services_with_reason(): void
    {
        // Mensual: ciclo no elegible. Anual ya en la fecha única: already_aligned. Anual suspendido: service_not_active.
        $order = $this->postJson('/api/v1/admin/orders', ['customer_id' => $this->rucCustomer, 'items' => [['plan_id' => $this->monthly, 'quantity' => 1]]], $this->key())->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/orders/{$order['id']}/approve", [], $this->key())->assertOk();
        $monthlyId = DB::table('services')->where('customer_id', $this->rucCustomer)->where('plan_id', $this->monthly)->value('id');
        $this->postJson("/api/v1/admin/services/{$monthlyId}/activate", [], $this->key())->assertOk();

        $alignedAlready = $this->annualService('2027-03-15'); // ya en la fecha única
        $suspended = $this->annualService('2026-08-10');
        $this->postJson("/api/v1/admin/services/{$suspended}/suspend", ['reason' => 'Prueba'], $this->key())->assertOk();

        $this->setUnifiedMarch15();

        $data = $this->postJson("/api/v1/admin/customers/{$this->rucCustomer}/billing-alignment/preview", [])->assertOk()->json('data');

        $reasons = collect($data['excluded'])->pluck('reason', 'service_id');
        $this->assertSame('cycle_not_eligible', $reasons[$monthlyId]);
        $this->assertSame('already_aligned', $reasons[$alignedAlready]);
        $this->assertSame('service_not_active', $reasons[$suspended]);
        $this->assertCount(0, $data['lines']);
    }

    /** La renovación automática recorre TODAS las organizaciones, no solo la "actual" (operadora). */
    public function test_renewal_runs_for_every_organization_not_only_the_current_one(): void
    {
        $today = now()->startOfDay()->toDateString();
        $service = $this->annualService($today); // vence hoy, en la organización operadora

        // Se fija como organización "actual" otra org vacía: antes el job solo facturaba la
        // organización resuelta por el planificador (la operadora); ahora recorre todas.
        $other = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $other, 'name' => 'Inquilino Vacío', 'slug' => 'vacio-'.Str::lower(Str::random(8)), 'kind' => 'tenant', 'is_operator' => false]);
        app(CurrentOrganization::class)->set($other);

        app()->call([new \App\Modules\Billing\Jobs\GenerateRenewalInvoices, 'handle']);

        // La suscripción de la operadora igual se renovó (factura creada y fecha avanzada un año).
        $this->assertSame(1, (int) DB::table('invoices')->whereRaw("custom->>'origin' = 'renewal'")->where('customer_id', $this->rucCustomer)->count());
        $this->assertSame(\App\Modules\Services\Support\Cycle::add($today, 'annual'), (string) DB::table('subscriptions')->where('service_id', $service)->value('next_invoice_date'));
    }
}
