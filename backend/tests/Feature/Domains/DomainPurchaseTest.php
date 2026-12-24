<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Domains\Connectors\RegistrarConnectorFactory;
use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Domains\Jobs\RegisterPurchasedDomain;
use App\Modules\Domains\Jobs\RenewCoveredDomains;
use App\Modules\Domains\Jobs\ResumeDomainRegistrations;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Compra de un dominio en la web, de punta a punta, con registrador y pasarela simulados (RN-ORD-017, RN-DOM-020 a 022). */
final class DomainPurchaseTest extends SalesFlowTestCase
{
    private const SECRET = 'whsec-test-only';

    /** @var array<string, array<string, mixed>> */
    private array $mp = [];

    private int $prefs = 0;

    private string $site;

    private string $plainToken;

    private string $registrar;

    private string $account;

    private string $registryStatus = 'available';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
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
            if (preg_match('#/v1/payments/(\d+)$#', $r->url(), $m) === 1) {
                return isset($this->mp[$m[1]]) ? Http::response($this->mp[$m[1]]) : Http::response(['message' => 'nf'], 404);
            }

            return Http::response([], 500);
        });

        // Sitio WP + token (scope read) directo en BD: un token read vale con el sitio en 'pending'.
        $org = DB::table('brands')->where('id', $this->brand)->value('organization_id');
        $this->site = (string) Str::uuid();
        DB::table('wp_sites')->insert(['id' => $this->site, 'organization_id' => $org, 'brand_id' => $this->brand, 'name' => 'Web', 'base_url' => 'https://www.marca-a.test/', 'kind' => 'wordpress', 'status' => 'pending']);
        $this->plainToken = 'hubwp_'.Str::random(40);
        DB::table('wp_site_tokens')->insert(['id' => (string) Str::uuid(), 'organization_id' => $org, 'wp_site_id' => $this->site, 'name' => 'Plugin', 'token_hash' => hash('sha256', $this->plainToken), 'token_last_four' => substr($this->plainToken, -4), 'scope' => 'read', 'expires_at' => now()->addYear()]);

        $provider = Provider::query()->create(['code' => 'SIM', 'name' => 'Registrador simulado', 'type' => 'registrar']);
        $this->registrar = (string) $provider->id;
        $this->account = (string) ProviderAccount::query()->create(['provider_id' => $provider->id, 'label' => 'sim', 'connector' => 'simulated_registrar', 'connector_enabled' => true, 'write_enabled' => true, 'status' => 'active'])->id;
        foreach (['com', 'pe'] as $tld) {
            DB::table('domain_extensions')->insert(['id' => Str::uuid(), 'organization_id' => $org, 'tld' => $tld, 'default_registrar_id' => $this->registrar, 'sellable_online' => true]);
            foreach (['register' => 5000, 'renew' => 6000] as $op => $price) {
                DB::table('domain_tld_prices')->insert(['id' => Str::uuid(), 'organization_id' => $org, 'tld' => $tld, 'provider_id' => $this->registrar, 'operation' => $op, 'cost_minor' => 1000, 'cost_currency' => 'USD', 'price_minor' => $price, 'currency' => 'PEN', 'effective_from' => now()->subMonth()->toDateString()]);
            }
        }
        $this->setting('orders.online.domain_purchase_enabled', true);
        $test = $this;
        $this->app->instance(DomainLookup::class, new class($test) implements DomainLookup
        {
            public function __construct(private readonly DomainPurchaseTest $test) {}

            public function lookup(string $label, string $tld): array
            {
                return ['status' => $this->test->registry(), 'whois' => null, 'protocol' => 'rdap'];
            }
        });
    }

    public function registry(): string
    {
        return $this->registryStatus;
    }

    private function setting(string $key, mixed $value): void
    {
        $this->setSetting($key, $value);
    }

    /** @return array<string, string> */
    private function auth(): array
    {
        $this->flushHeaders(); // sin el Origin del panel

        return ['Authorization' => "Bearer {$this->plainToken}", 'X-Hub-Plugin-Version' => '1.7.0'];
    }

    /** @param array<string, mixed> $overrides */
    private function buy(string $domain, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/public/wp/checkout/domain', $overrides + [
            'domain' => $domain, 'name' => 'Rosa Prueba Demo', 'email' => 'rosa@cliente.test', 'doc_type' => 'dni', 'doc_number' => '45678001', 'phone' => '+51 999 888 777',
            'address' => 'Av. Ejemplo 123', 'city' => 'Lima', 'state' => 'Lima', 'postal_code' => '15001', 'country' => 'PE', 'accept_terms' => true, 'price' => 1,
        ], $this->auth());
    }

    /** Paga la última factura como lo haría Mercado Pago. */
    private function pay(string $id = '900001'): void
    {
        $checkout = DB::table('payment_checkouts')->orderByDesc('created_at')->first();
        $this->mp[$id] = ['id' => (int) $id, 'status' => 'approved', 'status_detail' => 'accredited', 'external_reference' => 'inv:'.trim((string) $checkout->invoice_ids, '{}').":chk:{$checkout->id}", 'transaction_amount' => (int) $checkout->amount_minor / 100, 'currency_id' => 'PEN', 'fee_details' => []];
        $this->webhook($id)->assertOk();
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

    private function lastRun(string $domain): object
    {
        return DB::table('provisioning_runs')->where('operation', 'register_domain')->whereRaw("request->>'domain' = ?", [$domain])->orderByDesc('attempt')->first();
    }

    private function item(string $domain): string
    {
        return (string) DB::table('order_items')->whereRaw("config->>'domain' = ?", [$domain])->value('id');
    }

    /** Vuelve a correr el trabajo como lo haría la cola tras la espera. */
    private function again(string $domain, int $round = 1): void
    {
        app()->call([new RegisterPurchasedDomain((string) DB::table('orders')->value('organization_id'), $this->item($domain), $round), 'handle']);
    }

    public function test_quote_shows_the_total_with_tax_and_creates_nothing(): void
    {
        $q = $this->getJson('/api/v1/public/wp/checkout/domain?domain=MiEmpresa.com', $this->auth())->assertOk()->json('data');
        $this->assertSame(['miempresa.com', 'available', true, 5000, 900, 5900, 7080], [$q['domain'], $q['status'], $q['purchasable'], $q['subtotal_minor'], $q['tax_minor'], $q['amount_minor'], $q['renew_amount_minor']]);
        $this->assertSame(0, DB::table('invoices')->count());
        $this->registryStatus = 'unknown';
        $this->getJson('/api/v1/public/wp/checkout/domain?domain=miempresa.com', $this->auth())->assertJsonPath('data.purchasable', false);
        $this->assertProblem($this->getJson('/api/v1/public/wp/checkout/domain?domain=miempresa.xyz', $this->auth()), 422, 'validation_failed');
    }

    public function test_paid_domain_is_registered_once_and_belongs_to_the_buyer(): void
    {
        $res = $this->buy('miempresa.com')->assertCreated()->json('data');
        $this->assertSame(5900, $res['amount_minor'], 'el precio lo pone el servidor');
        $this->assertStringStartsWith('https://', (string) $res['redirect_url']);
        $this->assertSame(0, DB::table('domains')->count(), 'sin pago no se registra nada');
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(['draft', null], array_values((array) DB::table('invoices')->first(['status', 'number'])), 'ni se emite comprobante');

        $this->pay();
        $this->assertSame('paid', DB::table('invoices')->value('status'));
        $domain = DB::table('domains')->where('name', 'miempresa.com')->first();
        $this->assertNotNull($domain);
        $customer = DB::table('customers')->where('email', 'rosa@cliente.test')->value('id');
        $expires = now()->addYear()->toDateString();
        $this->assertSame([$customer, 'customer', $expires, 'api', $this->account], [$domain->customer_id, $domain->holder, $domain->registry_expires_at, $domain->sync_mode, $domain->provider_account_id]);
        $service = DB::table('services')->where('id', $domain->service_id)->first();
        $this->assertSame(['active', $expires], [$service->status, $service->commercial_due_date]);
        // Al renovar se cobra el precio de renovación, no el del registro.
        $this->assertSame(6000, (int) DB::table('subscriptions')->where('service_id', $service->id)->value('price_minor'));
        $this->assertSame(5000, (int) DB::table('order_items')->value('unit_price_minor'));
        $contact = DB::table('domain_contacts')->where('domain_id', $domain->id)->where('role', 'registrant')->first();
        $this->assertSame(['Rosa Prueba Demo', '+51.999888777'], [$contact->name, $contact->phone]);
        $this->assertSame([1, 1, 0], [DB::table('orders')->count(), DB::table('invoices')->count(), DB::table('tasks')->count()]);

        // El aviso de pago repetido y el trabajo repetido no compran otra vez.
        $this->webhook('900001')->assertOk();
        $this->again('miempresa.com');
        $this->assertSame([1, 1, 1], [DB::table('orders')->count(), DB::table('domains')->count(), DB::table('provisioning_runs')->where('operation', 'register_domain')->count()]);
        // Recién comprado no parece «ya pagado» para la renovación interna.
        $this->travel(355)->days();
        RenewCoveredDomains::dispatchSync();
        $this->assertSame($expires, DB::table('domains')->value('registry_expires_at'));
    }

    public function test_double_click_reuses_the_invoice_and_a_sold_domain_cannot_be_bought_again(): void
    {
        $this->buy('doble.com')->assertCreated();
        $this->buy('doble.com')->assertCreated();
        $this->pay();
        $this->assertProblem($this->buy('doble.com', ['email' => 'otra@cliente.test', 'doc_number' => '45678002']), 422, 'validation_failed');
        $this->assertSame(1, DB::table('invoices')->count());
    }

    public function test_rejects_what_cannot_be_sold(): void
    {
        foreach (['ocupado1.com', 'premium1.com'] as $name) {
            $this->assertProblem($this->buy($name), 422, 'validation_failed'); // lo dice el registrador aunque el registro lo dé por libre
        }
        $this->registryStatus = 'unknown';
        $this->assertProblem($this->buy('dudoso.com'), 422, 'validation_failed');
        $this->registryStatus = 'available';
        foreach ([['phone' => '999888777'], ['accept_terms' => false], ['address' => ''], ['doc_type' => 'ruc', 'doc_number' => '20123456786']] as $bad) {
            $this->assertProblem($this->buy('valido.com', $bad), 422, 'validation_failed');
        }
        DB::table('domain_extensions')->where('tld', 'com')->update(['sellable_online' => false]);
        $this->assertProblem($this->buy('valido.com'), 422, 'validation_failed');
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_it_is_off_until_the_owner_turns_it_on(): void
    {
        $this->setting('orders.online.domain_purchase_enabled', false);
        $this->assertProblem($this->buy('valido.pe'), 409, 'domain_purchase_disabled');
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_lost_answer_is_checked_before_buying_again(): void
    {
        $this->buy('corte1.com')->assertCreated();
        $this->pay();
        // Compró pero no respondió: el mismo intento lo encuentra en la cuenta.
        $this->assertSame(1, DB::table('domains')->where('name', 'corte1.com')->count());
        $this->assertSame(1, (int) $this->lastRun('corte1.com')->attempt);
    }

    public function test_silent_registrar_retries_and_then_asks_a_person(): void
    {
        $this->buy('caido1.com')->assertCreated(); // sin respuesta en la verificación previa: decide el registro
        Queue::fake([RegisterPurchasedDomain::class]);
        $this->pay();
        Queue::assertPushed(RegisterPurchasedDomain::class, 1);
        for ($i = 1; $i <= 5; $i++) {
            $this->again('caido1.com', $i - 1);
        }
        $run = $this->lastRun('caido1.com');
        $this->assertSame([5, 'failed', 'manual'], [(int) $run->attempt, $run->status, json_decode($run->response, true)['next']]);
        $this->assertSame(1, DB::table('tasks')->where('source_type', 'domain_operation')->count());
        $this->assertSame('pending', DB::table('services')->join('order_items', 'order_items.service_id', '=', 'services.id')->value('services.status'));
        $this->assertSame(0, DB::table('domains')->count());
    }

    public function test_rejection_creates_one_task_and_support_can_retry_or_complete_by_hand(): void
    {
        $this->buy('sinsaldo1.com')->assertCreated();
        $this->pay();
        $order = (string) DB::table('orders')->value('id');
        $url = "/api/v1/admin/orders/{$order}/domain-registrations";
        $this->withHeader('Origin', 'http://localhost');
        $this->actAs($this->admin);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.state', 'needs_attention')->assertJsonPath('data.0.message', 'Saldo insuficiente (simulado).');
        $item = $this->item('sinsaldo1.com');
        $this->postJson("{$url}/{$item}/retry")->assertOk()->assertJsonPath('meta.result', 'manual');
        $this->assertSame(1, DB::table('tasks')->count(), 'reintentar no repite la tarea');
        $this->assertProblem($this->postJson("{$url}/{$item}/complete", ['registry_expires_at' => now()->subDay()->toDateString()]), 422, 'validation_failed');
        $date = now()->addYear()->subDays(3)->toDateString();
        $this->postJson("{$url}/{$item}/complete", ['registry_expires_at' => $date, 'provider_account_id' => $this->account])->assertOk()
            ->assertJsonPath('data.0.state', 'registered')->assertJsonPath('data.0.registry_expires_at', $date);
        $this->assertSame($date, DB::table('services')->join('domains', 'domains.service_id', '=', 'services.id')->value('services.commercial_due_date'));
        $this->assertProblem($this->postJson("{$url}/{$item}/complete", ['registry_expires_at' => $date]), 409, 'domain_already_registered');
        $this->assertProblem($this->postJson("/api/v1/admin/orders/".Str::uuid()."/domain-registrations/{$item}/retry"), 404, 'not_found');
    }

    public function test_without_write_access_or_with_a_loss_nothing_is_bought(): void
    {
        DB::table('provider_accounts')->update(['write_enabled' => false]);
        $this->buy('manual1.pe')->assertCreated();
        $this->pay();
        $this->assertStringContainsString('no tiene un registrador conectado', $this->lastRun('manual1.pe')->last_error);

        DB::table('provider_accounts')->update(['write_enabled' => true]);
        DB::table('domain_tld_prices')->where('operation', 'register')->update(['cost_minor' => 5001, 'cost_currency' => 'PEN']);
        $this->again('manual1.pe');
        $this->assertStringContainsString('supera lo que pagó', $this->lastRun('manual1.pe')->last_error);
        $this->assertSame([], (array) Cache::get('simulated_registrar', []));
    }

    public function test_cancelled_order_is_never_registered(): void
    {
        Queue::fake([RegisterPurchasedDomain::class]);
        $this->buy('anulado.com')->assertCreated();
        $this->pay();
        DB::table('orders')->update(['status' => 'cancelled']);
        $this->again('anulado.com', 0);
        $this->assertSame([0, 0], [DB::table('domains')->count(), DB::table('provisioning_runs')->where('operation', 'register_domain')->count()]);
    }

    public function test_paid_purchases_left_behind_are_resumed(): void
    {
        Queue::fake([RegisterPurchasedDomain::class]);
        $this->buy('perdido.com')->assertCreated();
        $this->pay();
        $jobs = fn (): int => Queue::pushed(RegisterPurchasedDomain::class)->count();
        app()->call([new ResumeDomainRegistrations, 'handle']);
        $this->assertSame(1, $jobs());
        $this->travel(16)->minutes();
        DB::table('orders')->update(['payment_validated_at' => DB::raw("now() - interval '16 minutes'")]);
        app()->call([new ResumeDomainRegistrations, 'handle']);
        $this->assertSame(2, $jobs());
    }

    public function test_production_never_simulates_a_registrar(): void
    {
        $this->app['env'] = 'production';
        $factory = new RegistrarConnectorFactory;
        $this->assertFalse($factory->supports('simulated_registrar'));
        $this->assertFalse($factory->for('simulated_registrar')->isConfigured());
        $this->app['env'] = 'testing';
    }

    public function test_real_connectors_send_the_registrant_and_read_the_answer(): void
    {
        $holder = ['name' => 'Rosa Prueba Demo', 'company' => null, 'email' => 'rosa@cliente.test', 'phone' => '+51.999888777', 'address' => ['line1' => 'Av. Ejemplo 123', 'city' => 'Lima', 'state' => 'Lima', 'postal_code' => '15001', 'country' => 'PE']];
        $sent = [];
        $reply = ['nc' => '<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse><DomainCreateResult Domain="a.com" Registered="true" ChargedAmount="10.0"/></CommandResponse></ApiResponse>', 'ns' => ['reply' => ['code' => 302]]];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (HttpRequest $r) use (&$sent, &$reply) {
            $sent[] = $r;

            return Http::response(str_contains($r->url(), 'namesilo') ? $reply['ns'] : $reply['nc']);
        });
        $factory = new RegistrarConnectorFactory;
        $nc = $factory->for('namecheap', ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '1.2.3.4']);
        $this->assertTrue($nc->register('a.com', 1, $holder, ['ns1.a.test', 'ns2.a.test'], 'k')['ok']);
        $this->assertSame(['POST', 'namecheap.domains.create', 'Rosa', 'Prueba Demo', '+51.999888777', 'ns1.a.test,ns2.a.test'], [$sent[0]->method(), $sent[0]['Command'], $sent[0]['RegistrantFirstName'], $sent[0]['AuxBillingLastName'], $sent[0]['AdminPhone'], $sent[0]['Nameservers']]);
        $reply['nc'] = 'cualquier cosa';
        $this->assertTrue($nc->register('a.com', 1, $holder, [], 'k')['no_reply'], 'una respuesta ilegible no es un rechazo');

        $ns = $factory->for('namesilo', ['key' => 'k']);
        $this->assertStringContainsString('titular', $ns->register('a.com', 1, $holder, [], 'k')['warning']);
        $reply['ns'] = ['reply' => ['code' => 261, 'detail' => 'Domain unavailable']];
        $rejected = $ns->register('a.com', 1, $holder, [], 'k');
        $this->assertSame([false, false], [$rejected['ok'], isset($rejected['no_reply'])]);
    }
}
