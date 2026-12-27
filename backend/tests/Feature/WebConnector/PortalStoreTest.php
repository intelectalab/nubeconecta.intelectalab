<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Modules\Billing\Jobs\ReviewOnlineDrafts;
use App\Modules\Domains\Connectors\NamecheapConnector;
use App\Modules\Domains\Contracts\DomainLookup;
use App\Modules\Domains\Jobs\CheckDomainTransfers;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Billing\SalesFlowTestCase;
use Tests\Support\MercadoPagoFake;

/** El cliente contrata desde su área: planes, dominios y traslados, con registrador y pasarela simulados (RN-ORD-018, RN-DOM-023 a 025). */
final class PortalStoreTest extends SalesFlowTestCase
{
    use MercadoPagoFake;

    private const CODE = 'aB3-secreto!9';

    private User $client;

    /** @var array<string, mixed> */
    public array $registry = ['status' => 'registered', 'whois' => ['status' => ['active'], 'created_at' => '2020-01-01']];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeMercadoPago();
        $version = $this->getJson("/api/v1/admin/products/{$this->hostingProduct}")->json('data.version');
        $this->patchJson("/api/v1/admin/products/{$this->hostingProduct}", ['version' => $version, 'sellable_online' => true])->assertOk();
        $provider = (string) Provider::query()->create(['code' => 'SIM', 'name' => 'Registrador simulado', 'type' => 'registrar'])->id;
        ProviderAccount::query()->create(['provider_id' => $provider, 'label' => 'sim', 'connector' => 'simulated_registrar', 'connector_enabled' => true, 'write_enabled' => true, 'status' => 'active']);
        DB::table('domain_extensions')->insert(['id' => Str::uuid(), 'organization_id' => $this->org(), 'tld' => 'com', 'default_registrar_id' => $provider, 'sellable_online' => true]);
        foreach (['register' => 5000, 'renew' => 6000, 'transfer' => 4000] as $op => $price) {
            DB::table('domain_tld_prices')->insert(['id' => Str::uuid(), 'organization_id' => $this->org(), 'tld' => 'com', 'provider_id' => $provider, 'operation' => $op, 'cost_minor' => 1000, 'cost_currency' => 'USD', 'price_minor' => $price, 'currency' => 'PEN', 'effective_from' => '2020-01-01']);
        }
        $this->setSetting('orders.online.domain_purchase_enabled', true);
        $this->setSetting('portal.actions.domain_transfer.enabled', true);
        $test = $this;
        $this->app->instance(DomainLookup::class, new class($test) implements DomainLookup
        {
            public function __construct(private readonly PortalStoreTest $test) {}

            public function lookup(string $label, string $tld): array
            {
                return $this->test->registry + ['protocol' => 'rdap'];
            }
        });
        $this->client = $this->portalUser($this->rucCustomer, 'portal@cliente.test');
        $this->actAs($this->client);
    }

    private function org(): string
    {
        return (string) DB::table('organizations')->value('id');
    }

    /** @param array<string, mixed> $body */
    private function post2(string $path, array $body): TestResponse
    {
        return $this->postJson('/api/v1/portal/'.$path, $body, $this->key());
    }

    private function transfer(string $domain, string $code = self::CODE): TestResponse
    {
        return $this->post2('store/transfer', ['domain' => $domain, 'auth_code' => $code, 'accept_terms' => true]);
    }

    private function state(): string
    {
        return $this->getJson('/api/v1/portal/domain-transfers')->assertOk()->json('data.0.state');
    }

    public function test_client_buys_a_plan_for_his_own_account(): void
    {
        $store = $this->getJson('/api/v1/portal/store')->assertOk()->json('data');
        $this->assertSame([$this->monthly, 2348, true], [$store['plans'][0]['plan_id'], $store['plans'][0]['first_total_minor'], $store['plans'][0]['needs_domain']]);
        $this->assertStringNotContainsString('cost', json_encode($store));
        $this->assertProblem($this->post2('store/plan', ['plan_id' => $this->monthly, 'accept_terms' => true]), 422, 'validation_failed');
        $this->assertProblem($this->post2('store/plan', ['plan_id' => $this->monthly, 'domain' => 'mitienda.com']), 422, 'validation_failed');
        $res = $this->post2('store/plan', ['plan_id' => $this->monthly, 'domain' => 'mitienda.com', 'accept_terms' => true])->assertCreated()->json('data');
        $this->assertSame(2348, $res['amount_minor']);
        // Vuelve a su área, no a la web pública.
        Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), '/checkout/preferences') && str_starts_with((string) $r->data()['back_urls']['success'], 'https://portal.hub.test/?card_return='));
        $this->assertSame(0, DB::table('orders')->count());

        $this->payLast('8001');
        $service = DB::table('services')->sole();
        $this->assertSame([$this->rucCustomer, 'pending', 'mitienda.com'], [$service->customer_id, $service->status, json_decode($service->custom, true)['order']['domain']]);
        $this->assertSame(['paid'], DB::table('invoices')->pluck('status')->all(), 'una sola factura, ya pagada');
        $this->assertSame(1, DB::table('users')->where('type', 'customer')->count(), 'no crea otro usuario');
    }

    public function test_client_registers_a_domain_with_his_data(): void
    {
        $this->registry = ['status' => 'available', 'whois' => null];
        $this->assertSame(5900, $this->getJson('/api/v1/portal/store/domain?domain=nuevo.com')->assertOk()->json('data.amount_minor'));
        $form = ['domain' => 'nuevo.com', 'email' => 'portal@cliente.test', 'phone' => '+51 999 888 777', 'address' => 'Jr. Cliente 45', 'city' => 'Lima', 'state' => 'Lima', 'postal_code' => '15001', 'country' => 'PE', 'accept_terms' => true];
        $this->assertProblem($this->post2('store/domain', $form), 422, 'validation_failed'); // con RUC hace falta la persona titular
        $this->post2('store/domain', $form + ['holder_name' => 'Rosa Prueba'])->assertCreated();
        $this->payLast('8002');
        $domain = DB::table('domains')->sole();
        $this->assertSame(['nuevo.com', 'active', $this->rucCustomer], [$domain->name, $domain->status, $domain->customer_id]);
        $this->assertSame('Cliente RUC SAC', DB::table('domain_contacts')->where('role', 'registrant')->value('company'));
    }

    public function test_transfer_is_paid_requested_and_followed_until_it_arrives(): void
    {
        $q = $this->getJson('/api/v1/portal/store/transfer?domain=mio.com')->assertOk()->json('data');
        $this->assertSame([true, 4720, 7080], [$q['transferable'], $q['amount_minor'], $q['renew_amount_minor']]);
        $this->transfer('mio.com')->assertCreated();
        // El código solo existe cifrado: ni en facturas, ni en auditoría, ni en la clave de idempotencia.
        foreach (['invoices' => 'custom', 'audit_events' => 'after', 'order_items' => 'config'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->whereRaw("{$column}::text like ?", ['%'.self::CODE.'%'])->count(), $table);
        }
        $this->assertSame(1, DB::table('secrets')->whereNull('deleted_at')->count());
        $this->assertSame(0, DB::table('domain_operations')->count(), 'sin pago no se pide nada');

        $this->payLast('8003');
        $this->assertSame('in_transfer', $this->state());
        $this->assertSame(['pending_transfer', 'pending'], [DB::table('domains')->value('status'), DB::table('services')->value('status')]);
        $this->assertProblem($this->transfer('mio.com'), 422, 'validation_failed'); // no se paga dos veces

        CheckDomainTransfers::dispatchSync();
        $domain = DB::table('domains')->sole();
        $this->assertSame(['active', $this->rucCustomer], [$domain->status, $domain->customer_id]);
        $service = DB::table('services')->sole();
        $this->assertSame(['active', $domain->registry_expires_at], [$service->status, $service->commercial_due_date], 'conserva el tiempo que ya traía');
        $this->assertSame([6000, $domain->registry_expires_at], [(int) DB::table('subscriptions')->value('price_minor'), DB::table('subscriptions')->value('next_invoice_date')]);
        $this->assertSame('completed', DB::table('domain_operations')->value('status'));
        $this->assertSame(0, DB::table('secrets')->whereNull('deleted_at')->count(), 'el código se destruye');
        $this->assertSame('completed', $this->state());
    }

    public function test_wrong_code_can_be_replaced_by_the_client_without_paying_again(): void
    {
        $this->transfer('mio.com', 'MALCODIGO')->assertCreated();
        $this->payLast('8004');
        $item = $this->getJson('/api/v1/portal/domain-transfers')->json('data.0.id');
        $this->assertProblem($this->post2("domain-transfers/{$item}/auth-code", ['auth_code' => 'OTRO-1234']), 409, 'transfer_in_progress');
        CheckDomainTransfers::dispatchSync();
        $this->assertSame('needs_attention', $this->state());
        $this->assertSame(1, DB::table('tasks')->where('title', 'like', 'Trasladar el dominio mio.com%')->count());

        $this->post2("domain-transfers/{$item}/auth-code", ['auth_code' => 'OTRO-1234'])->assertOk()->assertJsonPath('data.0.state', 'in_transfer');
        CheckDomainTransfers::dispatchSync();
        $this->assertSame('completed', $this->state());
        $this->assertSame(1, DB::table('payments')->count());

        $this->actAs($this->admin);
        $this->actAs($this->portalUser($this->dniCustomer, 'otro@cliente.test'));
        $this->post2("domain-transfers/{$item}/auth-code", ['auth_code' => 'ROBO-1234'])->assertNotFound();
    }

    public function test_silent_registrar_is_never_asked_twice_without_a_person(): void
    {
        $this->transfer('corte.com')->assertCreated();
        $this->payLast('8005');
        $this->assertSame('needs_attention', $this->state());
        $this->assertSame(1, DB::table('provisioning_runs')->count());

        // Soporte comprueba que sí entró y anota la fecha real.
        $this->actAs($this->admin);
        $order = DB::table('orders')->value('id');
        $row = $this->getJson("/api/v1/admin/orders/{$order}/domain-registrations")->assertOk()->json('data.0');
        $this->assertSame(['transfer', 'needs_attention'], [$row['kind'], $row['state']]);
        $this->postJson("/api/v1/admin/orders/{$order}/domain-registrations/{$row['order_item_id']}/complete", ['registry_expires_at' => now()->addMonths(15)->toDateString()], $this->key())->assertOk()->assertJsonPath('data.0.state', 'completed');
        $this->assertSame('active', DB::table('domains')->value('status'));
    }

    public function test_domains_that_cannot_be_transferred_are_stopped_before_paying(): void
    {
        $cases = [
            ['status' => 'available', 'whois' => null], ['status' => 'unknown', 'whois' => null],
            ['status' => 'registered', 'whois' => ['status' => ['client transfer prohibited'], 'created_at' => '2020-01-01']],
            ['status' => 'registered', 'whois' => ['status' => ['clientTransferProhibited'], 'created_at' => '2020-01-01']],
            ['status' => 'registered', 'whois' => ['status' => [], 'created_at' => now()->subDays(20)->toDateString()]],
        ];
        foreach ($cases as $case) {
            $this->registry = $case;
            $this->assertFalse($this->getJson('/api/v1/portal/store/transfer?domain=mio.com')->assertOk()->json('data.transferable'));
            $this->assertProblem($this->transfer('mio.com'), 422, 'validation_failed');
        }
        $this->assertSame([0, 0], [DB::table('invoices')->count(), DB::table('secrets')->count()]);
    }

    public function test_switches_turn_each_purchase_off(): void
    {
        $this->setSetting('portal.actions.domain_transfer.enabled', false);
        $this->setSetting('portal.actions.purchase.enabled', false);
        $this->assertFalse($this->getJson('/api/v1/portal/store')->assertOk()->json('data.enabled'));
        $this->assertProblem($this->post2('store/plan', ['plan_id' => $this->monthly, 'domain' => 'mitienda.com', 'accept_terms' => true]), 409, 'portal_purchase_disabled');
        $this->assertProblem($this->transfer('mio.com'), 409, 'portal_purchase_disabled');
    }

    public function test_abandoned_transfer_destroys_the_code(): void
    {
        $this->transfer('mio.com')->assertCreated();
        $this->travel(4)->days();
        ReviewOnlineDrafts::dispatchSync();
        $this->assertSame([0, 0], [DB::table('invoices')->count(), DB::table('secrets')->whereNull('deleted_at')->count()]);
    }

    public function test_users_without_purchase_permission_see_nothing(): void
    {
        DB::table('user_roles')->where('user_id', $this->client->id)->update(['role_id' => DB::table('roles')->where('code', 'customer_user')->value('id')]);
        $this->actAs(User::query()->findOrFail($this->client->id));
        $this->getJson('/api/v1/portal/store')->assertForbidden();
        $this->transfer('mio.com')->assertForbidden();
    }

    public function test_namecheap_sends_the_code_by_post_and_reads_its_states(): void
    {
        $status = '<DomainTransferGetStatusResult TransferID="15" Status="Queued for submission" StatusID="-1" />';
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function (HttpRequest $r) use (&$status) {
            $body = str_contains($r->body(), 'transfer.create') ? '<DomainTransferCreateResult Domainname="mio.com" Transfer="true" TransferID="15" StatusID="-1" />' : $status;

            return Http::response('<?xml version="1.0"?><ApiResponse xmlns="http://api.namecheap.com/xml.response" Status="OK"><CommandResponse>'.$body.'</CommandResponse></ApiResponse>');
        });
        $nc = NamecheapConnector::make(['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '127.0.0.1']);
        $this->assertSame(['ok' => true, 'transfer_id' => '15'], $nc->transferIn('mio.com', self::CODE, 'k1'));
        Http::assertSent(fn (HttpRequest $r): bool => $r->method() === 'POST' && ! str_contains($r->url(), 'EPPCode') && $r->data()['EPPCode'] === 'base64:'.base64_encode(self::CODE));
        $this->assertSame('pending', $nc->transferStatus('mio.com', '15')['status']);
        foreach (['5' => 'completed', '32' => 'failed', '14' => 'pending', '-4' => 'failed'] as $id => $expected) {
            $status = '<DomainTransferGetStatusResult TransferID="15" Status="x" StatusID="'.$id.'" />';
            $this->assertSame($expected, $nc->transferStatus('mio.com', '15')['status'], (string) $id);
        }
        $status = '<DomainTransferGetStatusResult TransferID="15" Status="Waiting for EPP Transfer Code from Customer" StatusID="-22" />';
        $this->assertSame('pending', $nc->transferStatus('mio.com', '15')['status']);
    }
}
