<?php

declare(strict_types=1);

namespace Tests\Feature\Domains;

use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** El botón «Renovar» compra en el registrador y nunca mueve la fecha sin su confirmación (RN-DOM-001, 010 y 012). */
final class DomainRenewalTest extends SalesFlowTestCase
{
    private string $registryDate = '2027-01-10';

    /** ok | rejected | timeout (compra sin responder) | down (cae sin comprar) */
    private string $behaviour = 'ok';

    private bool $infoFails = false;

    private int $purchases = 0;

    private function fakeRegistrar(): void
    {
        Http::fake(function (Request $request) {
            $ok = fn (string $body): string => '<ApiResponse Status="OK" xmlns="http://api.namecheap.com/xml.response"><CommandResponse>'.$body.'</CommandResponse></ApiResponse>';
            if ($request['Command'] === 'namecheap.domains.getInfo') {
                if ($this->infoFails) {
                    throw new ConnectionException('sin red');
                }

                return Http::response($ok('<DomainGetInfoResult DomainName="x"><DomainDetails><ExpiredDate>'.date('m/d/Y', strtotime($this->registryDate)).'</ExpiredDate></DomainDetails></DomainGetInfoResult>'));
            }
            if ($this->behaviour === 'rejected') {
                return Http::response('<ApiResponse Status="ERROR" xmlns="http://api.namecheap.com/xml.response"><Errors><Error Number="1">Insufficient funds</Error></Errors></ApiResponse>');
            }
            if ($this->behaviour !== 'down') {
                $this->purchases++;
                $this->registryDate = date('Y-m-d', strtotime($this->registryDate.' +'.$request['Years'].' year'));
            }
            if ($this->behaviour !== 'ok') {
                $this->infoFails = true;
                throw new ConnectionException('sin respuesta');
            }

            return Http::response($ok(''));
        });
    }

    private function domain(bool $write = true, bool $credentials = true, ?string $service = null, string $status = 'active'): string
    {
        $provider = Provider::query()->create(['code' => 'REG'.strtoupper(Str::random(4)), 'name' => 'Namecheap', 'type' => 'registrar']);
        $account = ProviderAccount::query()->create(['provider_id' => $provider->id, 'label' => 'reg', 'connector' => 'namecheap', 'connector_enabled' => true, 'write_enabled' => $write, 'status' => 'active']);
        if ($credentials) {
            app(VaultService::class)->storeConnectorCredentials('provider_account', (string) $account->id, 'api_token', 'Cred', ['api_user' => 'u', 'api_key' => 'k', 'username' => 'u', 'client_ip' => '1.2.3.4']);
        }
        $id = (string) Str::uuid();
        DB::table('domains')->insert(['id' => $id, 'organization_id' => DB::table('organizations')->value('id'), 'name' => strtolower(Str::random(8)).'.com', 'tld' => 'com', 'holder' => 'customer', 'customer_id' => $this->rucCustomer, 'service_id' => $service, 'provider_account_id' => $account->id, 'status' => $status, 'registry_expires_at' => '2027-01-10']);
        $this->fakeRegistrar();

        return $id;
    }

    private function renew(string $id, int $version = 1, int $years = 1)
    {
        return $this->postJson("/api/v1/admin/domains/{$id}/renew", ['years' => $years, 'version' => $version]);
    }

    private function date(string $id): string
    {
        return (string) DB::table('domains')->where('id', $id)->value('registry_expires_at');
    }

    private function wait(): void
    {
        $this->travel(3)->minutes();
    }

    public function test_renews_at_the_registrar_and_keeps_its_date(): void
    {
        $id = $this->domain(status: 'expired');
        $this->renew($id, years: 2)->assertOk()->assertJsonPath('meta.mode', 'registrar')->assertJsonPath('data.registry_expires_at', '2029-01-10')->assertJsonPath('data.status', 'active');
        Http::assertSent(fn (Request $r): bool => $r['Command'] === 'namecheap.domains.renew' && $r['Years'] == 2);
        $this->assertSame(1, $this->purchases);
        $this->assertSame('completed', DB::table('domain_operations')->where('domain_id', $id)->value('status'));
        // Un segundo clic con la ficha vieja no vuelve a comprar.
        $this->assertProblem($this->renew($id), 409, 'version_conflict');
        $this->assertSame(1, $this->purchases);
    }

    public function test_rejection_does_not_move_the_date_and_can_be_retried(): void
    {
        $id = $this->domain();
        $this->behaviour = 'rejected';
        $this->assertStringContainsString('Insufficient funds', (string) $this->renew($id)->assertStatus(400)->json('detail'));
        $this->assertSame('2027-01-10', $this->date($id));
        $this->assertSame('rejected', DB::table('domain_operations')->where('domain_id', $id)->value('status'));
        $this->behaviour = 'ok';
        $this->renew($id)->assertOk();
        $this->assertSame('2028-01-10', $this->date($id));
    }

    public function test_purchase_without_answer_is_never_bought_twice(): void
    {
        $id = $this->domain();
        $this->behaviour = 'timeout';
        $this->renew($id)->assertStatus(400);
        $this->assertSame(['2027-01-10', 'sent'], [$this->date($id), DB::table('domain_operations')->where('domain_id', $id)->value('status')]);

        [$this->behaviour, $this->infoFails] = ['ok', false];
        $this->assertProblem($this->renew($id), 409, 'renewal_in_progress');
        $this->wait();
        $this->renew($id)->assertOk()->assertJsonPath('data.registry_expires_at', '2028-01-10');
        $this->assertSame(1, $this->purchases);
        $this->assertSame(['completed'], DB::table('domain_operations')->where('domain_id', $id)->pluck('status')->all());
    }

    public function test_failure_before_buying_is_bought_on_retry(): void
    {
        $id = $this->domain();
        $this->behaviour = 'down';
        $this->renew($id)->assertStatus(400);
        [$this->behaviour, $this->infoFails] = ['ok', false];
        $this->wait();
        $this->renew($id)->assertOk()->assertJsonPath('data.registry_expires_at', '2028-01-10');
        $this->assertSame(1, $this->purchases);
    }

    public function test_registrar_already_renewed_or_unreachable_buys_nothing(): void
    {
        $id = $this->domain();
        $this->infoFails = true;
        $this->renew($id)->assertStatus(400);
        $this->assertSame('2027-01-10', $this->date($id));

        $this->infoFails = false;
        $this->registryDate = '2028-01-10';
        $this->assertProblem($this->renew($id), 409, 'registry_date_changed');
        $this->assertSame('2028-01-10', $this->date($id));
        $this->assertSame(0, $this->purchases);
    }

    public function test_domain_without_local_date_first_learns_the_real_one(): void
    {
        $id = $this->domain();
        DB::table('domains')->where('id', $id)->update(['registry_expires_at' => null]);
        $this->assertProblem($this->renew($id), 409, 'registry_date_changed');
        $this->assertSame(['2027-01-10', 0], [$this->date($id), $this->purchases]);
        $version = (int) DB::table('domains')->where('id', $id)->value('version');
        $this->renew($id, $version)->assertOk()->assertJsonPath('data.registry_expires_at', '2028-01-10');
    }

    public function test_read_only_or_unconfigured_account_does_not_fake_a_renewal(): void
    {
        $readOnly = $this->domain(write: false);
        $this->assertProblem($this->renew($readOnly), 409, 'registrar_write_disabled');
        $empty = $this->domain(credentials: false);
        $this->assertProblem($this->renew($empty), 409, 'registrar_not_configured');
        $this->assertSame(['2027-01-10', '2027-01-10', 0], [$this->date($readOnly), $this->date($empty), $this->purchases]);
        Http::assertNothingSent();
    }

    public function test_unpaid_invoice_blocks_the_purchase(): void
    {
        $this->approvedOrder(items: [['plan_id' => $this->monthly, 'quantity' => 1]]);
        $service = (string) DB::table('services')->where('plan_id', $this->monthly)->value('id');
        $id = $this->domain(service: $service);
        $this->assertProblem($this->renew($id), 409, 'renewal_unpaid');
        $this->assertSame(0, $this->purchases);

        DB::table('invoice_items')->where('service_id', $service)->update(['service_id' => null]);
        $this->renew($id)->assertOk();
    }

    public function test_domain_without_registrar_only_records_the_date(): void
    {
        $id = $this->postJson('/api/v1/admin/domains', ['name' => 'manual.pe', 'holder' => 'company', 'registry_expires_at' => '2027-01-10'])->assertCreated()->json('data.id');
        $this->renew($id)->assertOk()->assertJsonPath('meta.mode', 'manual')->assertJsonPath('data.registry_expires_at', '2028-01-10');
    }
}
