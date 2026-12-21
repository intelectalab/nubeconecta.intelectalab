<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Services\Totp;
use App\Modules\Services\Models\Subscription;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantBillingService;
use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\TenancyBillingSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Billing\SalesFlowTestCase;

/**
 * M-TEN Fase 2 — cobro de la suscripción SaaS al inquilino (D-37: auto-sembrar
 * desde saas_plans). Reutiliza las fixtures del operador de SalesFlowTestCase
 * (marca, entidad emisora, series F001/B001, IGV 18 %, medio de pago con tarjeta).
 */
final class TenantBillingTest extends SalesFlowTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    private User $operatorSuperadmin;

    private string $operatorId;

    /** @var array<string, array<string, mixed>> pagos que "tiene" la API de MP */
    private array $mp = [];

    private int $prefs = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operatorId = (string) Organization::query()->where('is_operator', true)->value('id');
        $this->operatorSuperadmin = $this->makeUser(['superadmin'], self::PASSWORD, mfa: true);

        // Planes SaaS del operador (uno con 2 meses gratis al año) + catálogo de facturación.
        app(CurrentOrganization::class)->set($this->operatorId);
        SaasPlan::query()->create(['code' => 'basico', 'name' => 'Básico', 'price_minor' => 9900, 'currency' => 'PEN',
            'annual_free_months' => 2, 'is_public' => true, 'is_featured' => true, 'status' => 'active']);
        SaasPlan::query()->create(['code' => 'pro', 'name' => 'Pro', 'price_minor' => 24900, 'currency' => 'PEN',
            'annual_free_months' => 0, 'is_public' => true, 'status' => 'active']);
        app(TenancyBillingSeeder::class)->run();

        // Medio de pago con tarjeta del operador (RefreshDatabase siembra una sola vez por
        // ejecución: en la suite completa puede sembrar primero una clase sin BillingSeeder).
        DB::table('payment_methods')->insertOrIgnore([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'organization_id' => $this->operatorId,
            'code' => 'card_gateway', 'name' => 'Tarjeta de crédito o débito', 'kind' => 'card_gateway',
            'connector' => null, 'fee_percent' => '0', 'fee_fixed_minor' => 0, 'pass_to_customer' => false,
            'requires_proof' => false, 'available_in_portal' => true, 'is_active' => true, 'instructions' => '{}',
        ]);

        config([
            'app.url' => 'https://api.hub.test',
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.portal_url' => 'https://portal.hub.test',
            'hub.billing.card_gateway.mercadopago.access_token' => 'TEST-token-only',
            'hub.billing.card_gateway.mercadopago.webhook_secret' => 'whsec-test-only',
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        app(CurrentOrganization::class)->set($this->operatorId);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            if (preg_match('#/checkout/preferences/([^/?]+)$#', $r->url(), $m) === 1 && $r->method() === 'GET') {
                return Http::response(['id' => $m[1], 'init_point' => 'https://www.mercadopago.com.pe/x?p='.$m[1], 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/x?p='.$m[1]]);
            }
            if (str_ends_with($r->url(), '/checkout/preferences')) {
                return Http::response(['id' => 'pref-'.(++$this->prefs), 'init_point' => 'https://www.mercadopago.com.pe/x?p=p', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/x?p=p'], 201);
            }
            if (preg_match('#/v1/payments/(\d+)$#', $r->url(), $m) === 1) {
                return isset($this->mp[$m[1]]) ? Http::response($this->mp[$m[1]]) : Http::response(['message' => 'not found'], 404);
            }

            return Http::response([], 500);
        });
    }

    public function test_seeder_mirrors_saas_plans_into_the_billing_catalog(): void
    {
        $product = DB::table('products')->where('organization_id', $this->operatorId)->where('code', 'NUBE-SAAS')->first();
        $this->assertNotNull($product);
        $this->assertSame('recurring', $product->billing_type);

        $monthly = DB::table('plans')->where('code', 'SAAS-basico-M')->first();
        $annual = DB::table('plans')->where('code', 'SAAS-basico-A')->first();
        $this->assertSame('monthly', $monthly->cycle);
        $this->assertSame('annual', $annual->cycle);
        $this->assertSame(9900, (int) DB::table('plan_prices')->where('plan_id', $monthly->id)->value('price_minor'));
        // 2 meses gratis → 10 × 9900.
        $this->assertSame(99000, (int) DB::table('plan_prices')->where('plan_id', $annual->id)->value('price_minor'));
    }

    public function test_subscribe_builds_the_sales_chain_and_is_idempotent(): void
    {
        [$account] = $this->makeTenant('hosting-sub', 'adminsub@hostingsub.test', 'basico', 'monthly');

        app(CurrentOrganization::class)->set($this->operatorId);
        $result = app(TenantBillingService::class)->subscribe($account->refresh());
        $invoice = $result['invoice'];

        $account->refresh();
        $this->assertNotNull($account->operator_customer_id);
        $this->assertNotNull($account->operator_service_id);
        $this->assertSame('issued', $invoice->status);
        $this->assertSame(11682, $invoice->total_minor); // 9900 + 18 % IGV
        $this->assertDatabaseHas('subscriptions', ['service_id' => $account->operator_service_id, 'status' => 'active', 'price_minor' => 9900]);
        $this->assertSame('active', DB::table('services')->where('id', $account->operator_service_id)->value('status'));

        // Idempotente: una segunda llamada no crea otro cliente/servicio/pedido.
        $customerId = $account->operator_customer_id;
        $serviceId = $account->operator_service_id;
        app(CurrentOrganization::class)->set($this->operatorId);
        $again = app(TenantBillingService::class)->subscribe($account->refresh());
        $this->assertSame($serviceId, $again['service']->id);
        $this->assertSame(1, DB::table('services')->where('customer_id', $customerId)->count());
        $this->assertSame(1, DB::table('orders')->where('customer_id', $customerId)->count());
    }

    public function test_paying_the_invoice_activates_the_tenant(): void
    {
        [$account, $admin] = $this->makeTenant('hosting-pay', 'adminpay@hostingpay.test', 'basico', 'monthly');
        // Deja al inquilino "en prueba" para comprobar que el pago lo activa.
        DB::table('organizations')->where('id', $account->tenant_organization_id)->update(['saas_status' => 'trial', 'saas_renewal_date' => null]);

        app(CurrentOrganization::class)->set($this->operatorId);
        $result = app(TenantBillingService::class)->subscribe($account->refresh());
        $invoice = $result['invoice'];
        $next = (string) Subscription::query()->withoutGlobalScope('organization')->where('service_id', $account->operator_service_id)->value('next_invoice_date');

        // Pago aprobado por el importe exacto, confirmado por webhook (→ InvoicePaid → oyente).
        $checkout = $this->startPayment($account, $invoice->id);
        $this->mpPayment('5001', 'approved', $this->reference($checkout['id']), $invoice->total_minor / 100);
        $this->webhook('5001')->assertOk();

        $this->assertSame(0, (int) DB::table('invoices')->where('id', $invoice->id)->value('balance_minor'));
        $account->refresh();
        $this->assertSame('active', $account->status);
        $this->assertNotNull($account->activated_at);
        $this->assertDatabaseHas('organizations', [
            'id' => $account->tenant_organization_id, 'saas_status' => 'active', 'saas_renewal_date' => $next,
        ]);
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $account->id, 'to_status' => 'active']);
    }

    public function test_my_subscription_is_scoped_to_the_tenant(): void
    {
        [$accountA, $adminA] = $this->makeTenant('hosting-a', 'admina@hostinga.test', 'basico', 'monthly');
        [$accountB, $adminB] = $this->makeTenant('hosting-b', 'adminb@hostingb.test', 'pro', 'annual');

        app(CurrentOrganization::class)->set($this->operatorId);
        $invA = app(TenantBillingService::class)->subscribe($accountA->refresh())['invoice'];
        app(CurrentOrganization::class)->set($this->operatorId);
        app(TenantBillingService::class)->subscribe($accountB->refresh());

        // El inquilino A ve SOLO su factura.
        $this->actAs($adminA);
        $data = $this->getJson('/api/v1/admin/my-subscription')->assertOk()->json('data');
        $this->assertSame('basico', $data['plan']['code']);
        $this->assertCount(1, $data['invoices']);
        $this->assertSame($invA->id, $data['invoices'][0]['id']);
        // La disponibilidad del pago se evalúa en el contexto de la operadora (donde
        // vive el medio card_gateway), no en el del inquilino; si no, saldría false.
        $this->assertTrue($data['card_payment_available']);

        // La operadora (su superadmin) no es un inquilino → 404.
        $this->actAs($this->operatorSuperadmin);
        $this->getJson('/api/v1/admin/my-subscription')->assertNotFound();
    }

    public function test_tenant_can_start_card_payment_of_its_own_invoice(): void
    {
        [$account, $admin] = $this->makeTenant('hosting-mp', 'adminmp@hostingmp.test', 'basico', 'monthly');
        app(CurrentOrganization::class)->set($this->operatorId);
        app(TenantBillingService::class)->subscribe($account->refresh());

        $this->actAs($admin);
        $res = $this->postJson('/api/v1/admin/my-subscription/pay', [])->assertCreated()->json('data');
        $this->assertStringStartsWith('https://sandbox.mercadopago.com.pe/', $res['redirect_url']);
        $this->assertSame(1, DB::table('payment_checkouts')->count());
    }

    public function test_tenant_can_download_its_subscription_invoice_document(): void
    {
        [$account, $admin] = $this->makeTenant('hosting-doc', 'admindoc@hostingdoc.test', 'basico', 'monthly');
        app(CurrentOrganization::class)->set($this->operatorId);
        $invoice = app(TenantBillingService::class)->subscribe($account->refresh())['invoice'];

        $this->actAs($admin);
        // HTML imprimible por defecto.
        $html = $this->get("/api/v1/admin/my-subscription/invoices/{$invoice->id}/document");
        $html->assertOk();
        $this->assertStringContainsString('text/html', (string) $html->headers->get('Content-Type'));
        $html->assertSee($invoice->fullNumber());

        // PDF con ?format=pdf.
        $pdf = $this->get("/api/v1/admin/my-subscription/invoices/{$invoice->id}/document?format=pdf");
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
    }

    public function test_tenant_cannot_download_another_tenants_invoice(): void
    {
        [$accountA] = $this->makeTenant('hosting-da', 'da@hostingda.test', 'basico', 'monthly');
        [$accountB, $adminB] = $this->makeTenant('hosting-db', 'db@hostingdb.test', 'pro', 'annual');

        app(CurrentOrganization::class)->set($this->operatorId);
        $invA = app(TenantBillingService::class)->subscribe($accountA->refresh())['invoice'];
        app(CurrentOrganization::class)->set($this->operatorId);
        app(TenantBillingService::class)->subscribe($accountB->refresh());

        // B intenta bajar la factura de A → 404 (acotada a su propio operator_customer_id).
        $this->actAs($adminB);
        $this->get("/api/v1/admin/my-subscription/invoices/{$invA->id}/document")->assertNotFound();
    }

    public function test_tenant_can_change_its_own_plan(): void
    {
        [$account, $admin] = $this->makeTenant('hosting-cp', 'cp@hostingcp.test', 'basico', 'monthly');
        $pro = SaasPlan::query()->where('code', 'pro')->firstOrFail();

        $this->actAs($admin);
        $this->patchJson('/api/v1/admin/tenancy/my-subscription', ['saas_plan_id' => $pro->id])
            ->assertOk()->assertJsonPath('data.saas_plan_id', $pro->id);
        $this->assertDatabaseHas('tenant_accounts', ['id' => $account->id, 'saas_plan_id' => $pro->id]);
        $this->assertDatabaseHas('organizations', ['id' => $account->tenant_organization_id, 'saas_plan_id' => $pro->id]);

        // La operadora (su superadmin) no es un inquilino → 404.
        $this->actAs($this->operatorSuperadmin);
        $this->patchJson('/api/v1/admin/tenancy/my-subscription', ['saas_plan_id' => $pro->id])->assertNotFound();
    }

    public function test_tenant_schedules_cancellation_at_period_end_and_the_job_applies_it(): void
    {
        Storage::fake('local'); // la exportación del offboarding corre al cancelar
        [$account, $admin] = $this->makeTenant('hosting-cx', 'cx@hostingcx.test', 'basico', 'monthly');
        DB::table('tenant_accounts')->where('id', $account->id)->update(['status' => 'active', 'activated_at' => now()]);
        DB::table('organizations')->where('id', $account->tenant_organization_id)
            ->update(['saas_renewal_date' => now()->addDays(10)->toDateString(), 'saas_status' => 'active']);

        $this->actAs($admin);
        $res = $this->postJson('/api/v1/admin/tenancy/my-subscription/cancel', ['reason' => 'Ya no lo necesito'])->assertOk()->json('data');
        $this->assertSame('active', $res['status']);        // no cancela ahora mismo
        $this->assertNotNull($res['cancel_at']);
        $this->assertSame('active', (string) DB::table('tenant_accounts')->where('id', $account->id)->value('status'));

        // Llegada la fecha, el job diario del ciclo de vida la aplica (y genera la exportación).
        DB::table('tenant_accounts')->where('id', $account->id)->update(['cancel_at' => now()->subMinute()]);
        $this->artisan('tenancy:run-lifecycle')->assertSuccessful();
        $this->assertSame('cancelled', (string) DB::table('tenant_accounts')->where('id', $account->id)->value('status'));
        $this->assertDatabaseHas('tenant_lifecycle_events', ['tenant_account_id' => $account->id, 'to_status' => 'cancelled', 'actor_type' => 'system']);

        // El motivo es obligatorio.
        [, $admin2] = $this->makeTenant('hosting-cx2', 'cx2@hostingcx.test', 'basico', 'monthly');
        $this->actAs($admin2);
        $this->postJson('/api/v1/admin/tenancy/my-subscription/cancel', [])->assertStatus(422);
    }

    // --- helpers --------------------------------------------------------

    /**
     * Crea un inquilino (org + admin) y su cuenta de suscripción en la operadora.
     *
     * @return array{0: TenantAccount, 1: User}
     */
    private function makeTenant(string $slug, string $email, string $planCode, string $cycle): array
    {
        app(CurrentOrganization::class)->set($this->operatorId);
        $plan = SaasPlan::query()->where('code', $planCode)->firstOrFail();
        $result = app(TenantProvisioner::class)->create([
            'name' => ucfirst($slug), 'slug' => $slug, 'admin_name' => 'Admin', 'admin_email' => $email,
            'saas_plan_id' => $plan->id,
            // La prueba crea su propia cuenta (abajo) con el ciclo/estado que necesita.
            'skip_account' => true,
        ]);
        app(CurrentOrganization::class)->set($this->operatorId);

        $account = new TenantAccount;
        $account->forceFill([
            'organization_id' => $this->operatorId,
            'tenant_organization_id' => $result['organization']->id,
            'legal_name' => ucfirst($slug).' SAC', 'tax_id' => self::ruc(random_int(100, 9999)), 'country' => 'PE',
            'contact_name' => 'Admin', 'contact_email' => $email, 'contact_phone' => '999888777',
            'subdomain' => $slug, 'saas_plan_id' => $plan->id, 'billing_cycle' => $cycle,
            'status' => 'trial', 'trial_ends_at' => now()->addDays(14),
        ])->save();

        // El admin del inquilino sin cambio de clave forzado, para actuar en las pruebas de portal.
        $admin = $result['admin'];
        $admin->forceFill(['must_change_password' => false, 'mfa_secret' => Totp::generateSecret(), 'mfa_method' => 'totp', 'mfa_enabled_at' => now()])->save();

        return [$account->refresh(), $admin];
    }

    private function startPayment(TenantAccount $account, string $invoiceId): array
    {
        $invoice = \App\Modules\Billing\Models\Invoice::query()->findOrFail($invoiceId);
        $out = app(\App\Modules\Billing\Services\CardPaymentService::class)
            ->start($invoice, (string) $account->operator_customer_id, 'tenant-pay-'.$invoiceId, $account->contact_email);

        return ['id' => $out['checkout']->id, 'redirect_url' => $out['redirect_url']];
    }

    private function mpPayment(string $id, string $status, string $reference, float $amount, string $currency = 'PEN'): void
    {
        $this->mp[$id] = ['id' => (int) $id, 'status' => $status, 'status_detail' => 'accredited', 'external_reference' => $reference,
            'transaction_amount' => $amount, 'currency_id' => $currency, 'fee_details' => [['type' => 'mercadopago_fee', 'amount' => 1.0, 'fee_payer' => 'collector']]];
    }

    private function reference(string $checkoutId): string
    {
        $invoice = DB::table('payment_checkouts')->where('id', $checkoutId)->selectRaw('invoice_ids[1]::text as i')->value('i');

        return "inv:{$invoice}:chk:{$checkoutId}";
    }

    private function webhook(string $dataId): \Illuminate\Testing\TestResponse
    {
        $ts = time();
        $rid = 'req-'.$dataId.'-'.$ts;
        $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$rid};ts:{$ts};", 'whsec-test-only');

        return $this->postJson("/api/v1/webhooks/mercadopago?data.id={$dataId}&type=payment",
            ['id' => (int) ($ts.substr($dataId, -3)), 'action' => 'payment.updated', 'type' => 'payment', 'api_version' => 'v1', 'data' => ['id' => $dataId], 'live_mode' => false],
            ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $rid]);
    }
}
