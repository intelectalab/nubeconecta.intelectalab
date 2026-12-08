<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Events\InvoicePaid;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Checkout de autoservicio de la web: compra directa → factura + pago MP → acceso al portal + tarea. */
final class SelfServiceCheckoutTest extends SalesFlowTestCase
{
    private const SECRET = 'whsec-test-only';

    /** @var array<string, array<string, mixed>> */
    private array $mp = [];

    private int $prefs = 0;

    private string $site;

    private string $plainToken;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://api.hub.test',
            'hub.billing.card_gateway.driver' => 'mercadopago',
            'hub.billing.card_gateway.portal_url' => 'https://portal.hub.test',
            'hub.billing.card_gateway.mercadopago.access_token' => 'TEST-token-only',
            'hub.billing.card_gateway.mercadopago.webhook_secret' => self::SECRET,
            'hub.billing.card_gateway.mercadopago.sandbox' => true,
            'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            if (str_ends_with($r->url(), '/checkout/preferences')) {
                return Http::response(['id' => 'pref-'.(++$this->prefs), 'init_point' => 'https://www.mercadopago.com.pe/x', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/x'], 201);
            }
            if (preg_match('#/v1/payments/(\d+)$#', $r->url(), $m) === 1) {
                return isset($this->mp[$m[1]]) ? Http::response($this->mp[$m[1]]) : Http::response(['message' => 'nf'], 404);
            }

            return Http::response([], 500);
        });

        // El plan mensual ($this->monthly, 1990 PEN) pertenece a hostingProduct; lo hacemos vendible en línea.
        $ver = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $ver, 'sellable_online' => true])->assertOk();
        $this->postJson('/api/v1/admin/product-listings', ['product_id' => $this->hostingProduct, 'brand_id' => $this->brand, 'display_name' => ['es' => 'Hosting Emprendedor'], 'sellable_online' => true], $this->key())->assertCreated();

        // Sitio WP + token (scope read) directo en BD: un token read vale con el sitio en 'pending'.
        $org = DB::table('brands')->where('id', $this->brand)->value('organization_id');
        $this->site = (string) Str::uuid();
        DB::table('wp_sites')->insert(['id' => $this->site, 'organization_id' => $org, 'brand_id' => $this->brand, 'name' => 'Web', 'base_url' => 'https://www.marca-a.test/', 'kind' => 'wordpress', 'status' => 'pending']);
        $this->plainToken = 'hubwp_'.Str::random(40);
        DB::table('wp_site_tokens')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'wp_site_id' => $this->site, 'name' => 'Plugin', 'token_hash' => hash('sha256', $this->plainToken), 'token_last_four' => substr($this->plainToken, -4), 'scope' => 'read', 'expires_at' => now()->addYear()]);
    }

    /** @param array<string, mixed> $body */
    private function checkout(array $body): \Illuminate\Testing\TestResponse
    {
        $this->flushHeaders();

        return $this->postJson('/api/v1/public/wp/checkout', $body, ['Authorization' => "Bearer {$this->plainToken}", 'X-Hub-Plugin-Version' => '1.2.0']);
    }

    /** @return array<string, mixed> */
    private function validBuyer(array $overrides = []): array
    {
        return array_merge([
            'plan_id' => $this->monthly, 'name' => 'Bryan Compra', 'email' => 'bryan@cliente.test',
            'doc_type' => 'dni', 'doc_number' => '45678000', 'domain' => 'miempresa.pe',
        ], $overrides);
    }

    private function webhook(string $dataId): \Illuminate\Testing\TestResponse
    {
        $ts = (int) (microtime(true) * 1000);
        $rid = 'req-'.$dataId.'-'.$ts;
        $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$rid};ts:{$ts};", self::SECRET);

        return $this->postJson("/api/v1/webhooks/mercadopago?data.id={$dataId}&type=payment",
            ['id' => (int) ($ts.substr($dataId, -3)), 'action' => 'payment.updated', 'type' => 'payment', 'api_version' => 'v1', 'data' => ['id' => $dataId], 'live_mode' => false],
            ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $rid]);
    }

    public function test_checkout_creates_customer_invoice_and_mp_redirect(): void
    {
        Event::fake([InvoicePaid::class]);

        $res = $this->checkout($this->validBuyer())->assertCreated()->json('data');
        $this->assertStringStartsWith('https://sandbox.mercadopago.com.pe/', (string) $res['redirect_url']);
        $this->assertSame('PEN', $res['currency']);
        // Precio del servidor: 1990 neto + 18% IGV = 2348 (no se acepta precio del cliente).
        $this->assertSame(2348, (int) $res['amount_minor']);

        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->first();
        $this->assertNotNull($customer);
        $this->assertSame(['individual', 'dni', '45678000'], [$customer->type, $customer->tax_id_type, $customer->tax_id]);

        $invoice = DB::table('invoices')->where('customer_id', $customer->id)->first();
        $this->assertSame('issued', $invoice->status);
        $this->assertSame(2348, (int) $invoice->total_minor);
        $this->assertSame(2348, (int) $invoice->balance_minor);
        $this->assertTrue((bool) (json_decode((string) $invoice->custom, true)['self_service'] ?? false));
        $this->assertSame('miempresa.pe', json_decode((string) $invoice->custom, true)['domain'] ?? null);
        $this->assertSame(1, DB::table('payment_checkouts')->count());
    }

    public function test_plan_must_be_sellable_online_and_fields_required(): void
    {
        // Falta documento → 422.
        $this->assertProblem($this->checkout($this->validBuyer(['doc_number' => ''])), 422, 'validation_failed');

        // Plan no vendible en línea → rechazo.
        DB::table('product_listings')->where('product_id', $this->hostingProduct)->update(['sellable_online' => false]);
        $this->assertProblem($this->checkout($this->validBuyer()), 422, 'validation_failed');
    }

    public function test_paid_checkout_grants_portal_access_and_creates_admin_task(): void
    {
        $this->checkout($this->validBuyer())->assertCreated();
        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->value('id');
        $invoice = DB::table('invoices')->where('customer_id', $customer)->first();
        $checkout = DB::table('payment_checkouts')->where('customer_id', $customer)->first();
        $ref = "inv:{$invoice->id}:chk:{$checkout->id}";

        // Mercado Pago aprueba el pago por el monto exacto (2348 => 23.48).
        $this->mp['5001'] = ['id' => 5001, 'status' => 'approved', 'status_detail' => 'accredited', 'external_reference' => $ref,
            'transaction_amount' => 23.48, 'currency_id' => 'PEN', 'fee_details' => [['type' => 'mercadopago_fee', 'amount' => 1.0, 'fee_payer' => 'collector']]];
        $this->webhook('5001')->assertOk()->assertJsonPath('status', 'processed');

        // Factura pagada.
        $this->assertSame(0, (int) DB::table('invoices')->where('id', $invoice->id)->value('balance_minor'));

        // El comprador quedó con acceso al portal (contacto + usuario cliente → invitación disparada).
        $contact = DB::table('contacts')->where('customer_id', $customer)->whereRaw('lower(email) = ?', ['bryan@cliente.test'])->first();
        $this->assertNotNull($contact);
        $this->assertNotNull($contact->user_id);
        $user = DB::table('users')->where('id', $contact->user_id)->first();
        $this->assertSame(['customer', 'bryan@cliente.test'], [$user->type, $user->email]);
        $this->assertNull($user->password_hash); // aún sin activar: espera la invitación.

        // Tarea para el admin (activación manual).
        $task = DB::table('tasks')->where('customer_id', $customer)->first();
        $this->assertNotNull($task);
        $this->assertStringContainsString('Activar servicio', (string) $task->title);

        // Idempotencia: el mismo webhook no duplica tareas ni usuarios.
        $this->webhook('5001')->assertOk();
        $this->assertSame(1, DB::table('tasks')->where('customer_id', $customer)->count());
        $this->assertSame(1, DB::table('users')->where('email', 'bryan@cliente.test')->count());
    }
}
