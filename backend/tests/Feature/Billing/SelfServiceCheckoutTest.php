<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Jobs\ReviewOnlineDrafts;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Checkout de autoservicio de la web: compra directa → factura + pago MP → acceso al portal + tarea. */
final class SelfServiceCheckoutTest extends SalesFlowTestCase
{
    private const SECRET = 'whsec-test-only';

    /** @var array<string, array<string, mixed>> */
    private array $mp = [];

    private int $prefs = 0;

    private bool $mpDown = false;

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
            // Reuso de un checkout vigente: GET /checkout/preferences/{id} (checkoutUrl()).
            if (preg_match('#/checkout/preferences/[^/?]+$#', $r->url()) === 1) {
                return Http::response(['id' => 'pref', 'init_point' => 'https://www.mercadopago.com.pe/x', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/x']);
            }
            if (str_ends_with($r->url(), '/checkout/preferences')) {
                return Http::response(['id' => 'pref-'.(++$this->prefs), 'init_point' => 'https://www.mercadopago.com.pe/x', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/x'], 201);
            }
            if (str_contains($r->url(), '/v1/payments/search')) {
                $ref = $r->data()['external_reference'];

                return $this->mpDown ? Http::response([], 500)
                    : Http::response(['results' => array_values(array_filter($this->mp, fn (array $p): bool => $p['external_reference'] === $ref))]);
            }
            if (preg_match('#/v1/payments/(\d+)$#', $r->url(), $m) === 1) {
                return isset($this->mp[$m[1]]) ? Http::response($this->mp[$m[1]]) : Http::response(['message' => 'nf'], 404);
            }

            return Http::response([], 500);
        });

        // El plan mensual ($this->monthly, 1990 PEN) pertenece a hostingProduct; lo hacemos vendible en línea.
        // Marcar el producto «venta en línea» crea su ficha (product_listings) por marca de forma
        // automática (ProductController::syncOnlineListings): no hace falta crearla a mano.
        $ver = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $ver, 'sellable_online' => true])->assertOk();

        // Sitio WP + token (scope read) directo en BD: un token read vale con el sitio en 'pending'.
        $org = DB::table('brands')->where('id', $this->brand)->value('organization_id');
        $this->site = (string) Str::uuid();
        DB::table('wp_sites')->insert(['id' => $this->site, 'organization_id' => $org, 'brand_id' => $this->brand, 'name' => 'Web', 'base_url' => 'https://www.marca-a.test/', 'kind' => 'wordpress', 'status' => 'pending']);
        $this->plainToken = 'hubwp_'.Str::random(40);
        DB::table('wp_site_tokens')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'wp_site_id' => $this->site, 'name' => 'Plugin', 'token_hash' => hash('sha256', $this->plainToken), 'token_last_four' => substr($this->plainToken, -4), 'scope' => 'read', 'expires_at' => now()->addYear()]);
    }

    /** @param array<string, mixed> $body */
    private function checkout(array $body): TestResponse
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

    private function webhook(string $dataId): TestResponse
    {
        $ts = (int) (microtime(true) * 1000);
        $rid = 'req-'.$dataId.'-'.$ts;
        $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$rid};ts:{$ts};", self::SECRET);

        return $this->postJson("/api/v1/webhooks/mercadopago?data.id={$dataId}&type=payment",
            ['id' => (int) ($ts.substr($dataId, -3)), 'action' => 'payment.updated', 'type' => 'payment', 'api_version' => 'v1', 'data' => ['id' => $dataId], 'live_mode' => false],
            ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $rid]);
    }

    /** La landing llama al checkout con la CLAVE PUBLICABLE (scope embed) desde el navegador. */
    public function test_embed_key_can_start_checkout_from_the_browser(): void
    {
        $org = DB::table('brands')->where('id', $this->brand)->value('organization_id');
        $embedSite = (string) Str::uuid();
        DB::table('wp_sites')->insert(['id' => $embedSite, 'organization_id' => $org, 'brand_id' => $this->brand, 'name' => 'Landing', 'base_url' => 'https://landing.marca-a.test/', 'kind' => 'embed', 'status' => 'active', 'allowed_origins' => '{"https://www.marca-a.test"}']);
        $embedKey = 'hubpk_'.Str::random(40);
        DB::table('wp_site_tokens')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'wp_site_id' => $embedSite, 'name' => 'Widget', 'token_hash' => hash('sha256', $embedKey), 'token_last_four' => substr($embedKey, -4), 'scope' => 'embed', 'expires_at' => now()->addYear()]);

        // Apagada por defecto (RN-WCN-026): se activa en «Ventas en línea» y exige aceptar las condiciones.
        $this->setSetting('web_connector.embed.checkout_enabled', true);
        $this->flushHeaders();
        $this->postJson('/api/v1/public/wp/checkout', $this->validBuyer(), ['Authorization' => "Bearer {$embedKey}", 'Origin' => 'https://www.marca-a.test'])->assertStatus(422);
        $this->flushHeaders();
        $ok = $this->postJson('/api/v1/public/wp/checkout', $this->validBuyer(['accept_terms' => true]),
            ['Authorization' => "Bearer {$embedKey}", 'Origin' => 'https://www.marca-a.test']);
        $ok->assertCreated()->assertJsonPath('data.redirect_url', fn ($u) => is_string($u) && $u !== '');

        // Sin un origen permitido, la clave publicable no entra (límite de seguridad).
        $this->flushHeaders();
        $this->postJson('/api/v1/public/wp/checkout', $this->validBuyer(['email' => 'otro@cliente.test']),
            ['Authorization' => "Bearer {$embedKey}", 'Origin' => 'https://evil.test'])
            ->assertStatus(403);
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
        // Sin pago no hay comprobante: borrador sin número y nada enviado a SUNAT (RN-BIL-074).
        $this->assertSame(['draft', null, 'not_applicable', null], [$invoice->status, $invoice->number, $invoice->fiscal_status, $res['invoice_number']]);
        $this->assertSame(0, DB::table('einvoice_submissions')->count());
        $this->assertSame(2348, (int) $invoice->total_minor);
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

    public function test_hidden_or_deleted_plan_cannot_be_bought_by_uuid(): void
    {
        // Un plan borrado (soft-delete) deja de ser comprable aunque se conozca su UUID (P2).
        DB::table('plans')->where('id', $this->monthly)->update(['deleted_at' => now()]);
        $this->assertProblem($this->checkout($this->validBuyer()), 422, 'validation_failed');
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_checkout_cannot_issue_invoice_under_someone_elses_document(): void
    {
        Event::fake([InvoicePaid::class]);
        // Cliente ya registrado con su documento (DNI 45678000) y su propio correo.
        $this->postJson('/api/v1/admin/customers', [
            'type' => 'individual', 'legal_name' => 'Dueña Real', 'tax_id_type' => 'dni', 'tax_id' => '45678000',
            'country' => 'PE', 'currency' => 'PEN', 'email' => 'duena@real.test', 'origin_brand_id' => $this->brand,
        ])->assertCreated();

        // Un comprador con OTRO correo usa ese mismo documento: se rechaza; no se emite a su nombre.
        $this->assertProblem($this->checkout($this->validBuyer(['email' => 'atacante@mail.test'])), 422, 'validation_failed');
        $this->assertSame(0, DB::table('invoices')->count());

        // El dueño real (mismo documento + su correo en ficha) sí puede comprar, y reutiliza su cliente.
        $this->checkout($this->validBuyer(['email' => 'duena@real.test']))->assertCreated();
        $this->assertSame(1, DB::table('customers')->where('tax_id', '45678000')->count());
        $this->assertSame(1, DB::table('invoices')->count());
    }

    public function test_checkout_includes_selected_addon_in_invoice(): void
    {
        Event::fake([InvoicePaid::class]);
        $org = DB::table('brands')->where('id', $this->brand)->value('organization_id');
        $category = DB::table('products')->where('id', $this->hostingProduct)->value('category_id');

        // Producto complemento ("Respaldo extra") con plan mensual y precio 1000 neto, vendible en línea.
        $addon = $this->postJson('/api/v1/admin/products', ['code' => 'BACKUP', 'category_id' => $category, 'brand_id' => $this->brand, 'name' => 'Respaldo extra', 'billing_type' => 'recurring'])->assertCreated()->json('data.id');
        $ver = $this->getJson("/api/v1/admin/products/{$addon}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$addon}", ['version' => $ver, 'sellable_online' => true])->assertOk();
        // La ficha (product_listings) se crea sola al marcar «venta en línea».
        $addonPlan = $this->postJson('/api/v1/admin/plans', ['product_id' => $addon, 'code' => 'bk-m', 'name' => 'Mensual', 'cycle' => 'monthly'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/plan-prices', ['plan_id' => $addonPlan, 'currency' => 'PEN', 'price_minor' => 1000, 'effective_from' => '2020-01-01'])->assertCreated();
        DB::table('product_addons')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'product_id' => $this->hostingProduct, 'addon_product_id' => $addon, 'is_required' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // El listado para el checkout muestra el complemento con precio bruto (1000 + 18% = 1180).
        $this->flushHeaders();
        $list = $this->getJson('/api/v1/public/wp/checkout/addons?plan_id='.$this->monthly.'&currency=PEN', ['Authorization' => "Bearer {$this->plainToken}", 'X-Hub-Plugin-Version' => '1.2.0'])->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame($addon, $list[0]['addon_product_id']);
        $this->assertSame(1180, (int) $list[0]['price']['amount_minor']);

        // La compra con el complemento suma su línea: plan 2348 + addon 1180 = 3528.
        $res = $this->checkout($this->validBuyer(['addons' => [$addon]]))->assertCreated()->json('data');
        $this->assertSame(3528, (int) $res['amount_minor']);

        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->value('id');
        $invoice = DB::table('invoices')->where('customer_id', $customer)->first();
        $this->assertSame(3528, (int) $invoice->total_minor);
        $this->assertSame(2, DB::table('invoice_items')->where('invoice_id', $invoice->id)->count());
        $this->assertContains($addon, json_decode((string) $invoice->custom, true)['addons'] ?? []);
    }

    /** @param array<string, mixed> $overrides */
    private function coupon(string $code, array $overrides = []): string
    {
        $org = DB::table('brands')->where('id', $this->brand)->value('organization_id');
        $id = (string) Str::uuid();
        DB::table('coupons')->insert(array_merge([
            'id' => $id, 'organization_id' => $org, 'code' => $code, 'discount_type' => 'percent',
            'discount_percent' => 10, 'discount_minor' => null, 'currency' => null,
            'brand_id' => null, 'product_id' => null, 'valid_from' => null, 'valid_until' => null,
            'max_uses' => null, 'uses_count' => 0, 'is_active' => true, 'is_public' => false,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));

        return $id;
    }

    public function test_percent_coupon_discounts_first_period_and_counts_use(): void
    {
        Event::fake([InvoicePaid::class]);
        $id = $this->coupon('BIENVENIDA10'); // 10% sobre 1990 = 1791 neto; +18% IGV = 2113.

        $res = $this->checkout($this->validBuyer(['coupon_code' => 'bienvenida10']))->assertCreated()->json('data');
        $this->assertSame(2113, (int) $res['amount_minor']);

        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->value('id');
        $invoice = DB::table('invoices')->where('customer_id', $customer)->first();
        $this->assertSame(2113, (int) $invoice->total_minor);
        $custom = json_decode((string) $invoice->custom, true);
        $this->assertSame('BIENVENIDA10', $custom['coupon_code'] ?? null);
        $this->assertSame(199, $custom['coupon_discount_minor'] ?? null);
        $item = DB::table('invoice_items')->where('invoice_id', $invoice->id)->first();
        $this->assertStringContainsString('cupón BIENVENIDA10', (string) $item->description);
        $this->assertSame(1, (int) DB::table('coupons')->where('id', $id)->value('uses_count'));
    }

    public function test_fixed_coupon_in_matching_currency_discounts_amount(): void
    {
        Event::fake([InvoicePaid::class]);
        $this->coupon('MENOS5', ['discount_type' => 'fixed', 'discount_percent' => null, 'discount_minor' => 500, 'currency' => 'PEN']);

        // 1990 - 500 = 1490 neto; +18% IGV = 1758.
        $res = $this->checkout($this->validBuyer(['coupon_code' => 'MENOS5']))->assertCreated()->json('data');
        $this->assertSame(1758, (int) $res['amount_minor']);
    }

    public function test_invalid_or_out_of_scope_coupon_is_rejected(): void
    {
        // Inexistente.
        $this->assertProblem($this->checkout($this->validBuyer(['coupon_code' => 'NOPE'])), 422, 'validation_failed');

        // Inactivo.
        $this->coupon('OFF', ['is_active' => false]);
        $this->assertProblem($this->checkout($this->validBuyer(['coupon_code' => 'OFF'])), 422, 'validation_failed');

        // Vencido.
        $this->coupon('VIEJO', ['valid_until' => now()->subDay()->toDateString()]);
        $this->assertProblem($this->checkout($this->validBuyer(['coupon_code' => 'VIEJO'])), 422, 'validation_failed');

        // Agotado.
        $this->coupon('LLENO', ['max_uses' => 3, 'uses_count' => 3]);
        $this->assertProblem($this->checkout($this->validBuyer(['coupon_code' => 'LLENO'])), 422, 'validation_failed');

        // De otro producto (no el del plan comprado).
        $other = DB::table('products')->where('id', '!=', $this->hostingProduct)->value('id');
        $this->coupon('OTROPROD', ['product_id' => $other]);
        $this->assertProblem($this->checkout($this->validBuyer(['coupon_code' => 'OTROPROD'])), 422, 'validation_failed');

        // 'fixed' en otra moneda que la compra (PEN).
        $this->coupon('ENDOLARES', ['discount_type' => 'fixed', 'discount_percent' => null, 'discount_minor' => 500, 'currency' => 'USD']);
        $this->assertProblem($this->checkout($this->validBuyer(['coupon_code' => 'ENDOLARES'])), 422, 'validation_failed');
    }

    public function test_coupon_preview_returns_discount_and_totals_without_charging(): void
    {
        $this->coupon('BIENVENIDA10'); // 10%: original 2348, neto gravado 2113, descuento neto 199.
        $this->flushHeaders();
        $res = $this->postJson('/api/v1/public/wp/checkout/coupon',
            ['plan_id' => $this->monthly, 'currency' => 'PEN', 'coupon_code' => 'bienvenida10'],
            ['Authorization' => "Bearer {$this->plainToken}", 'X-Hub-Plugin-Version' => '1.2.0'])
            ->assertOk()->json('data');

        $this->assertSame('BIENVENIDA10', $res['code']);
        $this->assertSame(2348, (int) $res['original_minor']);
        $this->assertSame(199, (int) $res['discount_minor']);
        $this->assertSame(2113, (int) $res['amount_minor']);

        // Preview no crea ni cobra: ni cliente, ni factura, ni consumo de cupón.
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertSame(0, (int) DB::table('coupons')->where('code', 'BIENVENIDA10')->value('uses_count'));
    }

    public function test_coupon_preview_rejects_invalid_code(): void
    {
        $this->flushHeaders();
        $this->assertProblem($this->postJson('/api/v1/public/wp/checkout/coupon',
            ['plan_id' => $this->monthly, 'currency' => 'PEN', 'coupon_code' => 'NOPE'],
            ['Authorization' => "Bearer {$this->plainToken}", 'X-Hub-Plugin-Version' => '1.2.0']), 422, 'validation_failed');
    }

    public function test_checkout_without_coupon_is_unchanged(): void
    {
        Event::fake([InvoicePaid::class]);
        $res = $this->checkout($this->validBuyer(['coupon_code' => '']))->assertCreated()->json('data');
        $this->assertSame(2348, (int) $res['amount_minor']);
    }

    public function test_self_service_payment_returns_to_landing_not_portal(): void
    {
        // El comprador de la web no tiene portal: Mercado Pago debe volver a /gracias de
        // la web (base_url + /gracias), no al portal del cliente.
        $this->checkout($this->validBuyer())->assertCreated();

        Http::assertSent(function (HttpRequest $r): bool {
            if (! str_ends_with($r->url(), '/checkout/preferences')) {
                return false;
            }
            $back = $r->data()['back_urls'] ?? [];

            return ($back['success'] ?? null) === 'https://www.marca-a.test/gracias'
                && ($back['failure'] ?? null) === 'https://www.marca-a.test/gracias'
                && ! str_contains((string) ($back['success'] ?? ''), 'portal.hub.test');
        });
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

        // El comprobante se emite con el pago, una sola vez, y queda pagado.
        $paid = DB::table('invoices')->where('id', $invoice->id)->first();
        $this->assertSame(['paid', 0, 2348], [$paid->status, (int) $paid->balance_minor, (int) $paid->total_minor]);
        $this->assertNotNull($paid->number);
        $this->assertNotSame('not_applicable', $paid->fiscal_status);
        $this->assertSame(1, DB::table('audit_events')->where('action', 'invoice.issued')->where('entity_id', $invoice->id)->count());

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

        // La compra queda como pedido aprobado y servicio pendiente, enlazados a la MISMA factura (RN-ORD-006/007).
        $order = DB::table('orders')->where('customer_id', $customer)->sole();
        $service = DB::table('services')->where('customer_id', $customer)->sole();
        $this->assertSame(['approved', $invoice->id], [$order->status, $order->invoice_id]);
        $this->assertSame('pending', $service->status);
        $this->assertSame($service->id, $task->service_id);
        $this->assertStringContainsString($service->code, (string) $task->description);
        $this->assertSame(1, DB::table('invoice_items')->where('invoice_id', $invoice->id)->where('service_id', $service->id)->count());
        $this->assertSame(1, DB::table('invoices')->where('customer_id', $customer)->count());

        // Correo de confirmación de compra (independiente de la invitación al portal):
        // detalle y total, dirigido al correo del comprador y ligado a la factura.
        $confirm = DB::table('notification_deliveries')
            ->where('event', 'checkout.purchase_confirmation')
            ->where('entity_id', $invoice->id)->first();
        $this->assertNotNull($confirm);
        $this->assertSame('bryan@cliente.test', $confirm->recipient_address);
        $this->assertStringContainsString('23.48', (string) $confirm->body_snapshot);

        // Idempotencia: el mismo webhook no duplica tareas, usuarios ni correos de confirmación.
        $this->webhook('5001')->assertOk();
        $this->assertSame(1, DB::table('tasks')->where('customer_id', $customer)->count());
        $this->assertSame([1, 1], [DB::table('orders')->where('customer_id', $customer)->count(), DB::table('services')->where('customer_id', $customer)->count()]);
        $this->assertSame(1, DB::table('users')->where('email', 'bryan@cliente.test')->count());
        $this->assertSame(1, DB::table('notification_deliveries')->where('event', 'checkout.purchase_confirmation')->where('entity_id', $invoice->id)->count());
    }

    private function mpPayment(int $id, string $status = 'approved'): void
    {
        $c = DB::table('payment_checkouts')->orderByDesc('created_at')->first();
        $this->mp[(string) $id] = ['id' => $id, 'status' => $status, 'status_detail' => 'x', 'external_reference' => 'inv:'.trim((string) $c->invoice_ids, '{}').':chk:'.$c->id,
            'transaction_amount' => (int) $c->amount_minor / 100, 'currency_id' => 'PEN', 'fee_details' => []];
    }

    private function review(): void
    {
        ReviewOnlineDrafts::dispatchSync();
    }

    public function test_rejected_payment_issues_nothing(): void
    {
        $this->checkout($this->validBuyer())->assertCreated();
        $this->mpPayment(6001, 'rejected');
        $this->webhook('6001')->assertOk();
        $this->assertSame(['draft', null], array_values((array) DB::table('invoices')->first(['status', 'number'])));
        $this->assertSame([0, 0], [DB::table('payments')->count(), DB::table('orders')->count()]);
    }

    public function test_abandoned_purchase_is_discarded_and_returns_the_coupon(): void
    {
        $coupon = $this->coupon('UNICO', ['max_uses' => 1]);
        $this->checkout($this->validBuyer(['coupon_code' => 'UNICO']))->assertCreated();
        $this->travel(71)->hours();
        $this->review();
        $this->assertSame(1, DB::table('invoices')->count(), 'antes del plazo se conserva');

        $this->travel(2)->hours();
        $this->mpDown = true;
        $this->review();
        $this->assertSame(1, DB::table('invoices')->count(), 'si Mercado Pago no responde, no se descarta');

        $this->mpDown = false;
        $this->review();
        $this->assertSame([0, 0], [DB::table('invoices')->count(), DB::table('invoice_items')->count()]);
        $this->assertSame(0, (int) DB::table('coupons')->where('id', $coupon)->value('uses_count'));
        $this->assertSame(1, DB::table('audit_events')->where('action', 'invoice.discarded')->count());
    }

    public function test_pending_payment_is_kept_and_a_lost_webhook_is_recovered(): void
    {
        $this->checkout($this->validBuyer())->assertCreated();
        $this->mpPayment(6002, 'pending');
        $this->webhook('6002')->assertOk();
        $this->travel(80)->hours();
        $this->review();
        $this->assertSame('draft', DB::table('invoices')->value('status'), 'un pago en proceso no se descarta');

        $this->mp['6002']['status'] = 'approved'; // el aviso de aprobación nunca llegó
        $this->review();
        $this->assertSame('paid', DB::table('invoices')->value('status'));
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_paid_purchase_that_could_not_be_issued_is_issued_later(): void
    {
        $this->checkout($this->validBuyer())->assertCreated();
        DB::table('document_series')->update(['is_active' => false]);
        $this->mpPayment(6003);
        $this->webhook('6003')->assertOk();
        $this->assertSame(['draft', 1, 0], [DB::table('invoices')->value('status'), DB::table('payments')->where('status', 'validated')->count(), DB::table('payment_allocations')->count()]);
        $this->travel(80)->hours();
        $this->review();
        $this->assertSame('draft', DB::table('invoices')->value('status'), 'lo cobrado nunca se descarta');

        // Tampoco se cobra una compra nueva que no se podría emitir.
        $this->assertProblem($this->checkout($this->validBuyer(['domain' => 'otra.pe'])), 409, 'series_missing');

        DB::table('document_series')->update(['is_active' => true]);
        $this->review();
        $this->review();
        $paid = DB::table('invoices')->whereNotNull('number')->sole();
        $this->assertSame(['paid', 0], [$paid->status, (int) $paid->balance_minor]);
        $this->assertSame([1, 1, 1], [DB::table('payments')->count(), DB::table('payment_allocations')->count(), DB::table('orders')->count()]);
    }

    public function test_fulfillment_task_is_delegated_to_the_support_role(): void
    {
        // La tarea de aprovisionar queda asignada al primer usuario activo del rol responsable
        // (settings web_connector.self_service.fulfillment_role, por defecto "support").
        $support = $this->makeUser(['support']);

        $this->checkout($this->validBuyer(['email' => 'rol@cliente.test', 'doc_number' => '45678111']))->assertCreated();
        $customer = DB::table('customers')->where('email', 'rol@cliente.test')->value('id');
        $invoice = DB::table('invoices')->where('customer_id', $customer)->first();
        $checkout = DB::table('payment_checkouts')->where('customer_id', $customer)->first();
        $ref = "inv:{$invoice->id}:chk:{$checkout->id}";

        $this->mp['6001'] = ['id' => 6001, 'status' => 'approved', 'status_detail' => 'accredited', 'external_reference' => $ref,
            'transaction_amount' => round(((int) $invoice->total_minor) / 100, 2), 'currency_id' => 'PEN', 'fee_details' => []];
        $this->webhook('6001')->assertOk()->assertJsonPath('status', 'processed');

        $task = DB::table('tasks')->where('customer_id', $customer)->first();
        $this->assertNotNull($task);
        $this->assertSame($support->id, $task->assignee_id);
        $this->assertSame('support', json_decode((string) $task->custom, true)['fulfillment_role'] ?? null);
    }

    public function test_resubmitting_same_cart_reuses_invoice(): void
    {
        Event::fake([InvoicePaid::class]);
        $first = $this->checkout($this->validBuyer())->assertCreated()->json('data');
        $second = $this->checkout($this->validBuyer())->assertCreated()->json('data');

        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->value('id');
        // Un reenvío del MISMO carrito reusa la factura impaga: no crea una segunda.
        $this->assertSame(1, DB::table('invoices')->where('customer_id', $customer)->count());
        $this->assertSame((int) $first['amount_minor'], (int) $second['amount_minor']);
    }

    public function test_different_cart_creates_a_separate_invoice(): void
    {
        Event::fake([InvoicePaid::class]);
        $this->checkout($this->validBuyer(['domain' => 'uno.pe']))->assertCreated();
        $this->checkout($this->validBuyer(['domain' => 'dos.pe']))->assertCreated();

        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->value('id');
        // Un carrito distinto (otro dominio) sí crea su propia factura.
        $this->assertSame(2, DB::table('invoices')->where('customer_id', $customer)->count());
    }

    public function test_resubmit_with_coupon_does_not_double_count_use(): void
    {
        Event::fake([InvoicePaid::class]);
        $id = $this->coupon('BIENVENIDA10');
        $this->checkout($this->validBuyer(['coupon_code' => 'bienvenida10']))->assertCreated();
        $this->checkout($this->validBuyer(['coupon_code' => 'bienvenida10']))->assertCreated();

        $customer = DB::table('customers')->where('email', 'bryan@cliente.test')->value('id');
        // El reenvío reusa la factura: ni duplica el comprobante ni recuenta el cupón.
        $this->assertSame(1, DB::table('invoices')->where('customer_id', $customer)->count());
        $this->assertSame(1, (int) DB::table('coupons')->where('id', $id)->value('uses_count'));
    }
}
