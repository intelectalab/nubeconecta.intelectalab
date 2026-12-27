<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\User;
use App\Modules\Billing\Jobs\GenerateRenewalInvoices;
use App\Modules\Billing\Jobs\ReviewOnlineDrafts;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Jobs\ApplyPlanChange;
use App\Modules\Services\Jobs\RunServiceRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\FakeOrgGateways;
use Tests\Support\MercadoPagoFake;

/** El cliente cambia de plan, renueva por adelantado y cancela desde su área (RN-SRV-030 a RN-SRV-036). */
final class ServiceSelfCareTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private RecordingWhmGateway $whm;

    private User $client;

    private string $service;

    private string $category;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__.'/ProviderSyncTest.php'; // WHM simulado
        $this->fakeMercadoPago();
        $this->travelTo('2026-03-01 10:00:00');
        $this->category = (string) DB::table('products')->where('id', $this->hostingProduct)->value('category_id');
        $this->sell($this->hostingProduct);
        DB::table('plan_prices')->update(['effective_from' => '2020-01-01', 'setup_fee_minor' => 0]);
        $this->approvedOrder(items: [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $this->service = (string) DB::table('services')->value('id');
        $this->postJson("/api/v1/admin/services/{$this->service}/activate", [], $this->key())->assertOk();
        // Sin la factura inicial del pedido: el servicio está al día hasta el 01/04.
        app(InvoiceService::class)->discardDraft(Invoice::query()->firstOrFail(), 'prueba');
        $this->whm = new RecordingWhmGateway;
        $this->app->bind(OrgConnectorGateways::class, fn () => new FakeOrgGateways(whm: $this->whm));
        $this->client = $this->portalUser($this->rucCustomer, 'portal@cliente.test');
        $this->client->forceFill(['email_verified_at' => now()])->save();
    }

    private function sell(string $product): void
    {
        $version = $this->getJson("/api/v1/admin/products/{$product}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$product}", ['version' => $version, 'sellable_online' => true])->assertOk();
    }

    /** Otro plan mensual de la misma categoría, con su paquete de WHM. */
    private function plan(string $code, int $price, int $diskMb): string
    {
        $this->actAs($this->admin);
        $product = $this->postJson('/api/v1/admin/products', ['code' => $code, 'category_id' => $this->category, 'brand_id' => $this->brand, 'name' => 'Hosting '.$code, 'billing_type' => 'recurring'])->assertCreated()->json('data.id');
        $this->sell($product);
        $plan = $this->postJson('/api/v1/admin/plans', ['product_id' => $product, 'code' => 'p-'.$code, 'name' => 'Mensual', 'cycle' => 'monthly'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/plan-prices', ['plan_id' => $plan, 'currency' => 'PEN', 'price_minor' => $price, 'effective_from' => '2020-01-01'])->assertCreated();
        DB::table('hosting_package_specs')->insert(['id' => (string) Str::uuid(), 'organization_id' => $this->org(), 'product_id' => $product, 'whm_package' => 'pkg_'.$code, 'disk_mb' => $diskMb]);

        return $plan;
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }

    private function hostingAccount(int $usedMb = 100): void
    {
        $this->actAs($this->admin);
        $resource = $this->postJson('/api/v1/admin/resources', ['type' => 'hosting_node', 'name' => 'nodo'])->assertCreated()->json('data.id');
        $node = $this->postJson('/api/v1/admin/hosting-nodes', ['resource_id' => $resource, 'kind' => 'reseller', 'hostname' => 'nodo.example.test'])->assertCreated()->json('data.id');
        DB::table('hosting_accounts')->insert(['id' => (string) Str::uuid(), 'organization_id' => $this->org(), 'hosting_node_id' => $node, 'username' => 'mitienda', 'primary_domain' => 'mitienda.example.test', 'service_id' => $this->service, 'customer_id' => $this->rucCustomer, 'status' => 'active', 'disk_used_mb' => $usedMb]);
    }

    /** @return array<string, mixed> */
    private function offer(): array
    {
        $this->actAs($this->client);

        return $this->getJson("/api/v1/portal/services/{$this->service}/options")->assertOk()->json('data');
    }

    private function portal(string $path, array $body = []): \Illuminate\Testing\TestResponse
    {
        $this->actAs($this->client);

        return $this->postJson("/api/v1/portal/services/{$this->service}/{$path}", $body, $this->key());
    }

    private function row(): object
    {
        return DB::table('service_requests')->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    private function sub(): object
    {
        return DB::table('subscriptions')->where('service_id', $this->service)->first();
    }

    /** Un solo correo de ese aviso, con el dato esperado. */
    private function assertMailed(string $event, string $text): void
    {
        $rows = DB::table('notification_deliveries')->where('event', $event)->get();
        $this->assertCount(1, $rows, $event);
        $this->assertStringContainsString($text, (string) json_encode($rows[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function test_upgrade_charges_only_the_remaining_days_and_applies_when_paid(): void
    {
        $plan = $this->plan('PRO', 3980, 10240);
        $this->hostingAccount();
        $this->travelTo('2026-03-17 09:00:00'); // quedan 15 de 31 días
        $quote = $this->offer()['plan_change']['plans'][0];
        // 1990×15/31 = 962; 3980×15/31 = 1925; diferencia 963 + IGV 173.
        $this->assertSame(['upgrade', 15, 31, 962, 1925, 963, 1136], [$quote['direction'], $quote['days_left'], $quote['days_total'], $quote['credit_minor'], $quote['charge_minor'], $quote['difference_minor'], $quote['total_minor']]);

        $this->assertProblem($this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => 1]), 409, 'quote_changed');
        $res = $this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => 1136])->assertCreated()->json('data');
        $this->assertStringStartsWith('https://', $res['redirect_url']);
        $this->assertSame('pending_payment', $res['request']['status']);
        $this->assertSame($this->monthly, DB::table('services')->value('plan_id'), 'sin pago no cambia nada');
        $this->assertSame([], $this->whm->calls);

        $this->payLast('7001');
        $this->notifyPayment('7001'); // aviso repetido
        $this->assertSame([['package', 'mitienda']], $this->whm->calls);
        $this->assertSame('completed', $this->row()->status);
        $this->assertMailed('service.plan_changed', 'Hosting PRO');
        $service = DB::table('services')->first();
        $this->assertSame([$plan, 'Hosting PRO · Mensual', '2026-04-01'], [$service->plan_id, $service->label, $service->commercial_due_date], 'el vencimiento no cambia');
        $this->assertSame(3980, (int) $this->sub()->price_minor, 'la renovación usa el precio nuevo');
        $this->assertSame(10240, (int) DB::table('hosting_accounts')->value('disk_quota_mb'));
        $this->assertSame('paid', DB::table('invoices')->where('id', $this->row()->invoice_id)->value('status'));
    }

    public function test_provider_failure_keeps_the_plan_and_asks_for_help(): void
    {
        $plan = $this->plan('PRO', 3980, 10240);
        $this->hostingAccount();
        $this->whm->ok = false;
        $this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => $this->offer()['plan_change']['plans'][0]['total_minor']])->assertCreated();
        $this->payLast('7002');
        $this->assertSame('needs_attention', $this->row()->status);
        $this->assertSame($this->monthly, DB::table('services')->value('plan_id'));
        $this->assertSame(1, DB::table('tasks')->where('source_type', 'change_request')->count());
        // El cliente no ve el detalle técnico.
        $mine = $this->offer()['requests'][0];
        $this->assertSame('applying', $mine['status']);
        $this->assertArrayNotHasKey('last_error', $mine);

        // Soporte lo reintenta con el servidor ya disponible.
        $this->whm->ok = true;
        $this->actAs($this->admin);
        $id = $this->row()->id;
        $this->getJson('/api/v1/admin/service-requests?filter[group]=attention')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("/api/v1/admin/service-requests/{$id}/retry", [], $this->key())->assertOk();
        $this->assertSame(['completed', $plan], [$this->row()->status, DB::table('services')->value('plan_id')]);
        $this->assertProblem($this->postJson("/api/v1/admin/service-requests/{$id}/complete", [], $this->key()), 409, 'invalid_transition');
    }

    public function test_service_without_connector_is_completed_by_staff(): void
    {
        $plan = $this->plan('PRO', 3980, 10240); // sin cuenta de hosting enlazada
        $this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => $this->offer()['plan_change']['plans'][0]['total_minor']])->assertCreated();
        $this->payLast('7003');
        $this->assertSame('needs_attention', $this->row()->status);
        $this->actAs($this->admin);
        $this->postJson('/api/v1/admin/service-requests/'.$this->row()->id.'/complete', [], $this->key())->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertSame($plan, DB::table('services')->value('plan_id'));
    }

    public function test_downgrade_waits_for_the_due_date_without_refund_and_renews_cheaper(): void
    {
        $plan = $this->plan('MINI', 990, 1024);
        $this->hostingAccount();
        $q = $this->offer()['plan_change']['plans'][0];
        $this->assertSame(['downgrade', 0, '2026-04-01'], [$q['direction'], $q['total_minor'], $q['effective_on']]);
        $res = $this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => 0])->assertCreated()->json('data');
        $this->assertSame(['scheduled', null], [$res['request']['status'], $res['redirect_url']]);
        $this->assertSame(0, DB::table('payment_checkouts')->count());

        // La renovación que ya se factura antes de vencer sale con el plan nuevo.
        $this->travelTo('2026-03-25 08:00:00');
        app()->call([new GenerateRenewalInvoices, 'handle']);
        $line = DB::table('invoice_items')->where('period_start', '2026-04-01')->first();
        $this->assertSame([990, 'Renovación · Hosting MINI · Mensual'], [(int) $line->subtotal_minor, $line->description]);
        $this->assertProblem($this->portal('requests/'.$this->row()->id.'/withdraw'), 409, 'renewal_already_billed');
        RunServiceRequests::dispatchSync();
        $this->assertSame([], $this->whm->calls, 'todavía no llega la fecha');

        $this->travelTo('2026-04-01 08:00:00');
        RunServiceRequests::dispatchSync();
        $this->assertSame([['package', 'mitienda']], $this->whm->calls);
        $this->assertSame([$plan, 990], [DB::table('services')->value('plan_id'), (int) $this->sub()->price_minor]);
    }

    public function test_plan_that_does_not_fit_is_rejected(): void
    {
        $plan = $this->plan('MINI', 990, 1024);
        $this->hostingAccount(5000);
        $this->assertNotNull($this->offer()['plan_change']['plans'][0]['blocked_reason']);
        $this->assertProblem($this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => 0]), 422, 'validation_failed');
        $this->assertSame(0, DB::table('service_requests')->count());
    }

    public function test_unpaid_change_can_be_replaced_withdrawn_or_expires(): void
    {
        $pro = $this->plan('PRO', 3980, 10240);
        $max = $this->plan('MAX', 5990, 20480);
        $total = fn (string $id): int => collect($this->offer()['plan_change']['plans'])->firstWhere('plan_id', $id)['total_minor'];
        [$proTotal, $maxTotal] = [$total($pro), $total($max)];
        $this->portal('plan-change', ['plan_id' => $pro, 'expected_total_minor' => $proTotal])->assertCreated();
        $this->portal('plan-change', ['plan_id' => $pro, 'expected_total_minor' => $proTotal])->assertCreated(); // reintento
        $this->assertSame(1, DB::table('service_requests')->count());
        $this->portal('plan-change', ['plan_id' => $max, 'expected_total_minor' => $maxTotal])->assertCreated(); // otro plan lo reemplaza
        $this->assertSame(['cancelled' => 1, 'pending_payment' => 1], DB::table('service_requests')->selectRaw('status, count(*) as n')->groupBy('status')->orderBy('status')->pluck('n', 'status')->all());
        $this->assertSame(1, DB::table('invoices')->where('status', 'draft')->count());
        $this->portal('requests/'.$this->row()->id.'/withdraw')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(0, DB::table('invoices')->where('status', 'draft')->count());

        $this->portal('plan-change', ['plan_id' => $pro, 'expected_total_minor' => $proTotal])->assertCreated();
        $this->travel(4)->days();
        ReviewOnlineDrafts::dispatchSync();
        $this->assertSame(0, DB::table('service_requests')->where('status', 'pending_payment')->count(), 'nadie pagó: se libera el servicio');
    }

    public function test_provider_without_answer_is_retried_later(): void
    {
        $plan = $this->plan('PRO', 3980, 10240);
        $this->hostingAccount();
        $this->app->bind(OrgConnectorGateways::class, fn () => new FakeOrgGateways(whm: new \App\Modules\Inventory\Connectors\UnconfiguredWhmConnector));
        $this->portal('plan-change', ['plan_id' => $plan, 'expected_total_minor' => $this->offer()['plan_change']['plans'][0]['total_minor']])->assertCreated();
        Queue::fake([ApplyPlanChange::class]);
        $this->payLast('7004');
        $id = (string) $this->row()->id;
        app()->call([new ApplyPlanChange($this->org(), $id, 0), 'handle']);
        $this->assertSame('applying', $this->row()->status);
        Queue::assertPushed(ApplyPlanChange::class, fn (ApplyPlanChange $j): bool => $j->round === 1 && $j->delay !== null);
        app()->call([new ApplyPlanChange($this->org(), $id, 3), 'handle']);
        $this->assertSame('needs_attention', $this->row()->status);
    }

    public function test_early_renewal_extends_the_service_once(): void
    {
        $r = $this->offer()['renewal'];
        $this->assertSame([true, '2026-04-01', '2026-04-30', 2348], [$r['available'], $r['period_start'], $r['period_end'], $r['total_minor']]);
        $this->portal('renewal', ['expected_total_minor' => 2348])->assertCreated();
        $this->portal('renewal', ['expected_total_minor' => 2348])->assertCreated();
        $this->assertSame(1, DB::table('invoices')->where('status', 'draft')->count(), 'dos clics, un cobro');
        $this->assertSame('2026-04-01', $this->sub()->next_invoice_date);

        $this->payLast('7005');
        $this->notifyPayment('7005');
        $this->assertSame(['2026-05-01', '2026-05-01'], [$this->sub()->next_invoice_date, DB::table('services')->value('commercial_due_date')]);
        $this->travelTo('2026-03-28 08:00:00');
        app()->call([new GenerateRenewalInvoices, 'handle']);
        $this->assertSame(0, DB::table('invoice_items')->where('period_start', '2026-04-01')->where('invoice_id', '<>', DB::table('invoices')->where('status', 'paid')->value('id'))->count(), 'ese mes no se cobra dos veces');
        $this->travelTo('2026-04-28 08:00:00');
        app()->call([new GenerateRenewalInvoices, 'handle']);
        $this->assertSame(1, DB::table('invoice_items')->where('period_start', '2026-05-01')->count(), 'y el siguiente sí');
    }

    public function test_renewal_is_refused_with_an_unpaid_invoice_or_paid_too_far_ahead(): void
    {
        DB::table('subscriptions')->update(['next_invoice_date' => '2027-06-01']);
        $this->assertProblem($this->portal('renewal', ['expected_total_minor' => 2348]), 409, 'renewed_far_ahead');
        DB::table('subscriptions')->update(['next_invoice_date' => '2026-04-01']);
        $this->travelTo('2026-03-10 08:00:00');
        $this->actAs($this->admin);
        app()->call([new GenerateRenewalInvoices, 'handle']);
        $this->postJson('/api/v1/admin/invoices/'.DB::table('invoices')->where('status', 'draft')->value('id').'/issue', [], $this->key())->assertOk();
        $this->assertProblem($this->portal('renewal', ['expected_total_minor' => 2348]), 409, 'invoice_unpaid');
        $this->assertNotNull($this->offer()['renewal']['invoice_id'], 'se le lleva a pagar esa factura');
    }

    public function test_cancellation_is_confirmed_by_staff_and_runs_at_the_due_date(): void
    {
        $this->hostingAccount();
        $this->portal('cancellation', ['when' => 'end_of_period', 'reason' => 'Cierro el negocio'])->assertCreated()->assertJsonPath('data.status', 'requested');
        $this->assertSame('active', DB::table('services')->value('status'), 'pedirla no corta el servicio');
        $this->assertProblem($this->portal('cancellation', ['when' => 'immediate', 'reason' => 'Otra vez']), 409, 'request_open');
        $id = $this->row()->id;
        $this->assertSame(1, DB::table('tasks')->where('source_id', $id)->count());

        $this->actAs($this->makeUser(['documentation']));
        $this->postJson("/api/v1/admin/service-requests/{$id}/approve", [], $this->key())->assertForbidden();
        $this->actAs($this->admin);
        $this->postJson("/api/v1/admin/service-requests/{$id}/approve", [], $this->key())->assertOk()->assertJsonPath('data.status', 'scheduled');
        $this->assertMailed('service.cancellation_scheduled', '01/04/2026');
        $this->travelTo('2026-03-28 08:00:00');
        app()->call([new GenerateRenewalInvoices, 'handle']);
        $this->assertSame(0, DB::table('invoices')->where('status', '<>', 'void')->count(), 'no se factura otro mes');

        $this->travelTo('2026-04-01 08:00:00');
        RunServiceRequests::dispatchSync();
        $this->assertSame(['cancelled', 'completed'], [DB::table('services')->value('status'), $this->row()->status]);
        $this->assertSame([['suspend', 'mitienda']], $this->whm->calls, 'la cuenta se suspende, no se borra');
    }

    public function test_cancellation_can_be_rejected_or_withdrawn(): void
    {
        $this->portal('cancellation', ['when' => 'immediate', 'reason' => 'Es caro'])->assertCreated();
        $this->actAs($this->admin);
        $id = $this->row()->id;
        $this->assertProblem($this->postJson("/api/v1/admin/service-requests/{$id}/reject", [], $this->key()), 422, 'validation_failed');
        $this->postJson("/api/v1/admin/service-requests/{$id}/reject", ['note' => 'Le ofrecemos un plan menor'], $this->key())->assertOk();
        $this->assertMailed('service.request_rejected', 'Le ofrecemos un plan menor');
        $this->assertSame('Le ofrecemos un plan menor', $this->offer()['requests'][0]['resolution_note']);

        $this->portal('cancellation', ['when' => 'end_of_period', 'reason' => 'Ya no lo uso'])->assertCreated();
        $this->actAs($this->admin);
        $this->postJson('/api/v1/admin/service-requests/'.$this->row()->id.'/approve', [], $this->key())->assertOk();
        $this->assertFalse(DB::table('services')->value('auto_renew'));
        $this->portal('requests/'.$this->row()->id.'/withdraw')->assertOk();
        $this->assertTrue(DB::table('services')->value('auto_renew'));
        $this->travelTo('2026-03-10 08:00:00');
        app()->call([new GenerateRenewalInvoices, 'handle']);
        $this->assertSame(1, DB::table('invoice_items')->where('period_start', '2026-04-01')->count(), 'vuelve a renovarse');
    }

    public function test_other_customers_and_limited_users_cannot_touch_the_service(): void
    {
        $this->actAs($this->admin);
        $other = $this->portalUser($this->dniCustomer, 'otro@cliente.test');
        $mine = $this->service;
        $this->actAs($other);
        $this->getJson("/api/v1/portal/services/{$mine}/options")->assertNotFound();
        $this->postJson("/api/v1/portal/services/{$mine}/cancellation", ['when' => 'immediate', 'reason' => 'No es mío'], $this->key())->assertNotFound();
        DB::table('user_roles')->where('user_id', $other->id)->update(['role_id' => DB::table('roles')->where('code', 'customer_user')->value('id')]);
        $this->actAs(User::query()->findOrFail($other->id));
        $this->postJson("/api/v1/portal/services/{$mine}/cancellation", ['when' => 'immediate', 'reason' => 'Sin permiso'], $this->key())->assertForbidden();
        $this->assertSame(0, DB::table('service_requests')->count());
    }
}
