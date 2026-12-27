<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Modules\Billing\Jobs\CheckPendingEInvoices;
use App\Modules\Billing\Services\EInvoiceConnectorResolver;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use App\Modules\Vault\Services\VaultService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Nubefact y el SaaS propio como proveedores por empresa emisora (RN-BIL-021 y RN-BIL-070 a RN-BIL-073). */
final class EInvoiceProvidersTest extends SalesFlowTestCase
{
    private const ROUTE = 'https://api.nubefact.com/api/v1/0f1e2d3c-0000-4000-8000-000000000000';

    /** @var list<array<string, mixed>> */
    private array $sent = [];

    /** accepted | pending | rejected | timeout_sent | timeout_lost | unauthorized */
    private string $mode = 'accepted';

    private bool $exists = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['hub.billing.proofs.disk' => 'local', 'hub.outbound.allow_private_targets' => true]);
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '.xml')) {
                return Http::response('<Invoice/>');
            }
            if (str_ends_with($r->url(), '.cdr')) {
                return Http::response("PK\x03\x04cdr");
            }
            if (str_ends_with($r->url(), '.pdf')) {
                return Http::response('%PDF-1.4');
            }

            return str_contains($r->url(), 'nubefact') ? $this->nubefact($r) : $this->own($r);
        });
    }

    private function nubefact(Request $r)
    {
        $this->sent[] = $r->data();
        $op = $r['operacion'];
        $links = ['enlace_del_xml' => 'https://api.nubefact.com/x.xml', 'enlace_del_cdr' => 'https://api.nubefact.com/x.cdr', 'enlace_del_pdf' => 'https://api.nubefact.com/x.pdf'];
        if ($this->mode === 'unauthorized') {
            return Http::response(['errors' => 'No se pudo autenticar, token incorrecto o eliminado', 'codigo' => 10], 401);
        }
        if ($op === 'generar_comprobante') {
            if ($this->exists) {
                return Http::response(['errors' => 'Este documento ya existe en NubeFacT', 'codigo' => 23], 400);
            }
            if ($this->mode === 'timeout_lost') {
                throw new ConnectionException('sin red');
            }
            if ($this->mode === 'rejected') {
                return Http::response(['errors' => 'No puedes emitir comprobantes con esta serie', 'codigo' => 21], 400);
            }
            $this->exists = true;
            if ($this->mode === 'timeout_sent') {
                throw new ConnectionException('sin respuesta');
            }
        }
        if ($op === 'consultar_comprobante' && ! $this->exists) {
            return Http::response(['errors' => 'El documento indicado no existe o no fue enviado a NubeFacT', 'codigo' => 24], 400);
        }
        $pending = $this->mode === 'pending';

        return Http::response(['aceptada_por_sunat' => ! $pending, 'sunat_description' => $pending ? null : 'Ha sido aceptada', 'sunat_responsecode' => $pending ? null : '0'] + ($pending ? [] : $links) + (str_contains($op, 'anulacion') ? ['sunat_ticket_numero' => '1494358661332'] : []));
    }

    private function own(Request $r)
    {
        $this->sent[] = ['method' => $r->method(), 'url' => $r->url(), 'key' => $r->header('Idempotency-Key')[0] ?? null] + $r->data();
        if ($r->method() === 'POST') {
            $this->exists = true;
        } elseif (! $this->exists) {
            return Http::response(['message' => 'no'], 404);
        }

        return Http::response(['status' => $this->mode, 'reference' => 'R-1', 'code' => '0', 'message' => 'ok']);
    }

    private function issuerRuc(): string
    {
        return (string) DB::table('legal_entities')->value('tax_id');
    }

    private function connect(string $connector, ?string $ruc = null, bool $enabled = true): string
    {
        $provider = Provider::query()->create(['code' => 'EI'.strtoupper(Str::random(5)), 'name' => $connector, 'type' => 'einvoice']);
        $account = ProviderAccount::query()->create(['provider_id' => $provider->id, 'label' => $connector, 'connector' => $connector, 'connector_enabled' => $enabled, 'status' => 'active']);
        app(VaultService::class)->storeConnectorCredentials('provider_account', (string) $account->id, 'api_token', 'Cred', ['ruc' => $ruc ?? $this->issuerRuc()] + ($connector === 'nubefact'
            ? ['route_url' => self::ROUTE, 'token' => 'tok-secreto'] : ['base_url' => 'https://facturador.example.test/api', 'api_key' => 'clave-propia', 'webhook_secret' => 'firma-secreta']));

        return (string) $account->id;
    }

    /** @return array<string, mixed> */
    private function emit(): array
    {
        $order = $this->approvedOrder();
        $id = $this->getJson("/api/v1/admin/invoices?filter[order_id]={$order['id']}")->assertOk()->json('data.0.id');

        return $this->postJson("/api/v1/admin/invoices/{$id}/issue", [], $this->key())->assertOk()->json('data');
    }

    private function invoice(string $id): array
    {
        return $this->getJson("/api/v1/admin/invoices/{$id}")->assertOk()->json('data');
    }

    private function sweep(int $minutes = 0): void
    {
        $this->travel($minutes)->minutes();
        app()->call([new CheckPendingEInvoices, 'handle']);
    }

    public function test_nubefact_accepts_and_files_are_kept(): void
    {
        $this->connect('nubefact');
        $invoice = $this->emit();
        $this->assertSame(['accepted', 'nubefact', false], [$invoice['fiscal_status'], $invoice['einvoice']['provider'], $invoice['einvoice']['simulated']]);

        $p = $this->sent[0];
        $this->assertSame(['generar_comprobante', 1, 'F001', 1, 1, '6'], [$p['operacion'], $p['tipo_de_comprobante'], $p['serie'], $p['numero'], $p['sunat_transaction'], $p['cliente_tipo_de_documento']]);
        // Mismos importes que el comprobante, como texto decimal exacto: 192,30 + 34,61 = 226,91.
        $this->assertSame(['192.30', '34.61', '226.91', 1, now()->format('d-m-Y')], [$p['total_gravada'], $p['total_igv'], $p['total'], $p['moneda'], $p['fecha_de_emision']]);
        $this->assertSame(['39.80', '10.00', '142.50'], array_column($p['items'], 'subtotal'));
        $this->assertSame([1, 1, 1], array_column($p['items'], 'tipo_de_igv'));
        Http::assertSent(fn (Request $r) => $r->url() === self::ROUTE && $r->header('Authorization') === ['Token token="tok-secreto"']);

        $row = DB::table('einvoice_submissions')->where('invoice_id', $invoice['id'])->first();
        $this->assertNotNull($row->xml_file_id);
        $this->assertNotNull($row->cdr_file_id);
        $this->assertNotNull($row->pdf_file_id);
        $this->get("/api/v1/admin/invoices/{$invoice['id']}/einvoice/xml")->assertOk()->assertDownload($invoice['number'].'-xml.xml');
        $this->assertStringNotContainsString('tok-secreto', json_encode(DB::table('audit_events')->get()).json_encode($invoice));
    }

    public function test_the_account_must_have_the_issuer_ruc(): void
    {
        $this->connect('nubefact', '20999999999');
        $this->assertSame('fake', $this->emit()['einvoice']['provider'], 'otro RUC: no se usa esa cuenta');
        $this->assertSame([], $this->sent);
    }

    public function test_production_without_provider_never_simulates(): void
    {
        $this->app['env'] = 'production';
        $result = app(EInvoiceConnectorResolver::class)->forIssuer($this->issuerRuc())->submit([], 'k');
        $this->app['env'] = 'testing';
        $this->assertSame(['error', false], [$result['status'], $result['simulated']]);
        $this->assertStringContainsString('Conéctelo en Servicios externos', $result['message']);
    }

    public function test_lost_answer_is_checked_before_sending_again(): void
    {
        $this->connect('nubefact');
        $this->mode = 'timeout_sent';
        $invoice = $this->emit();
        $this->assertSame('pending', $invoice['fiscal_status']);

        $this->mode = 'accepted';
        $this->sweep(180);
        $this->assertSame('accepted', $this->invoice($invoice['id'])['fiscal_status']);
        $this->assertSame(['generar_comprobante', 'consultar_comprobante'], array_column($this->sent, 'operacion'), 'no se envió dos veces');
        $this->assertSame($invoice['number'], $this->invoice($invoice['id'])['number']);
    }

    public function test_a_send_that_never_arrived_is_retried(): void
    {
        $this->connect('nubefact');
        $this->mode = 'timeout_lost';
        $invoice = $this->emit();
        $this->mode = 'accepted';
        $this->sweep(180);
        $this->assertSame('accepted', $this->invoice($invoice['id'])['fiscal_status']);
        $this->assertSame(['generar_comprobante', 'consultar_comprobante', 'generar_comprobante'], array_column($this->sent, 'operacion'));
    }

    public function test_pending_at_sunat_is_queried_until_it_answers(): void
    {
        $this->connect('nubefact');
        $this->mode = 'pending';
        $invoice = $this->emit();
        $this->assertSame('pending', $invoice['fiscal_status']);
        $this->sweep(10);
        $this->assertSame('pending', $this->invoice($invoice['id'])['fiscal_status']);
        $this->mode = 'accepted';
        $this->sweep(10);
        $this->assertSame('accepted', $this->invoice($invoice['id'])['fiscal_status']);
        $this->assertCount(1, array_filter($this->sent, fn ($p) => $p['operacion'] === 'generar_comprobante'));
    }

    public function test_rejected_waits_for_a_person_and_keeps_its_number(): void
    {
        $this->connect('nubefact');
        $this->mode = 'rejected';
        $invoice = $this->emit();
        $this->assertSame(['rejected', '21'], [$invoice['fiscal_status'], $invoice['einvoice']['code']]);
        $this->assertTrue(DB::table('user_notifications')->where('type', 'einvoice_rejected')->exists());
        $this->mode = 'accepted';
        $this->sweep(180);
        $this->assertSame('rejected', $this->invoice($invoice['id'])['fiscal_status'], 'un rechazo no se reintenta solo');

        $admin = auth()->user();
        $this->actAs($this->makeUser(['sales'], mfa: true));
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$invoice['id']}/einvoice/retry", [], $this->key()), 403, 'forbidden');
        $this->actAs($admin);
        $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/einvoice/retry", [], $this->key())->assertStatus(202)->assertJsonPath('data.fiscal_status', 'accepted');
        $this->assertSame($invoice['number'], $this->invoice($invoice['id'])['number']);
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$invoice['id']}/einvoice/retry", [], $this->key()), 409, 'invalid_transition');
    }

    public function test_out_of_deadline_is_never_sent(): void
    {
        $this->connect('nubefact');
        $this->mode = 'unauthorized';
        $invoice = $this->emit();
        $this->assertSame('pending', $invoice['fiscal_status'], 'clave mala: el comprobante no tiene la culpa');
        $this->mode = 'accepted';
        $before = count($this->sent);
        $this->travel(4)->days();
        $this->sweep();
        $this->sweep(10);
        $late = $this->invoice($invoice['id']);
        $this->assertSame(['pending', true], [$late['fiscal_status'], $late['einvoice']['late']]);
        $this->assertCount($before, $this->sent);
        $this->assertSame(1, DB::table('user_notifications')->where('type', 'einvoice_late')->distinct()->count('type'));
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$invoice['id']}/einvoice/retry", [], $this->key()), 409, 'einvoice_deadline_passed');
    }

    public function test_void_waits_for_sunat(): void
    {
        $this->connect('nubefact');
        $invoice = $this->emit();
        $this->mode = 'pending';
        $r = $this->postJson("/api/v1/admin/invoices/{$invoice['id']}/void", ['reason' => 'Emitido por error'], $this->key())->assertOk()->json('data');
        $this->assertSame(['issued', 'accepted', true], [$r['status'], $r['fiscal_status'], $r['einvoice']['void_pending']]);
        $this->assertProblem($this->postJson("/api/v1/admin/invoices/{$invoice['id']}/void", ['reason' => 'Otra vez'], $this->key()), 409, 'einvoice_void_pending');
        $this->mode = 'accepted';
        $this->sweep(10);
        $r = $this->invoice($invoice['id']);
        $this->assertSame(['void', 'voided', 'Emitido por error'], [$r['status'], $r['fiscal_status'], $r['void_reason']]);
        $this->assertSame('consultar_anulacion', end($this->sent)['operacion']);
    }

    public function test_own_saas_contract_and_signed_webhook(): void
    {
        $account = $this->connect('own_einvoice');
        $this->mode = 'pending';
        $invoice = $this->emit();
        $id = $this->issuerRuc().'-01-F001-1';
        $this->assertSame(['POST', 'https://facturador.example.test/api/v1/documents', "invoice:{$invoice['id']}:issue", $id, '226.91'],
            [$this->sent[0]['method'], $this->sent[0]['url'], $this->sent[0]['key'], $this->sent[0]['id'], $this->sent[0]['totals']['total']]);
        $this->assertSame('pending', $invoice['fiscal_status']);

        $this->mode = 'accepted';
        $body = json_encode(['event_id' => 'evt-1', 'event' => 'document.updated', 'document_id' => $id, 'status' => 'rejected']);
        $send = function (string $secret, ?int $time = null) use ($body, $account) {
            $t = $time ?? time();

            return $this->call('POST', "/api/v1/webhooks/einvoice?account={$account}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_EINVOICE_SIGNATURE' => "t={$t},v1=".hash_hmac('sha256', $t.'.'.$body, $secret)], $body);
        };
        $this->assertProblem($send('otra-clave'), 401, 'invalid_signature');
        $this->assertProblem($send('firma-secreta', time() - 3600), 401, 'invalid_signature');
        $send('firma-secreta')->assertOk()->assertJsonPath('duplicate', false);
        // Manda lo que responde la consulta, no lo que dice el aviso.
        $this->assertSame('accepted', $this->invoice($invoice['id'])['fiscal_status']);
        $send('firma-secreta')->assertOk()->assertJsonPath('duplicate', true);
    }

    public function test_two_active_providers_need_an_explicit_choice(): void
    {
        $this->connect('nubefact');
        $this->connect('own_einvoice');
        $invoice = $this->emit();
        $this->assertSame('pending', $invoice['fiscal_status']);
        $this->assertStringContainsString('más de un proveedor', $invoice['einvoice']['message']);
        $this->assertSame([], $this->sent);
    }

    public function test_test_connection_reads_only(): void
    {
        $account = $this->connect('nubefact');
        $this->postJson("/api/v1/admin/provider-accounts/{$account}/test-connection")->assertOk()->assertJsonPath('data.ok', true);
        $this->assertSame(['consultar_comprobante'], array_column($this->sent, 'operacion'));
        $this->mode = 'unauthorized';
        $this->postJson("/api/v1/admin/provider-accounts/{$account}/test-connection")->assertOk()->assertJsonPath('data.ok', false);
    }
}
