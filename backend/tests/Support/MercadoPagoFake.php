<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Mercado Pago simulado para las pruebas de compra: preferencias, consulta, búsqueda y aviso firmado. */
trait MercadoPagoFake
{
    /** @var array<string, array<string, mixed>> */
    protected array $mp = [];

    private int $prefs = 0;

    /** Cuenta de Mercado Pago propia de la empresa; vacía = la general. */
    protected string $mpAccount = '';

    protected function fakeMercadoPago(): void
    {
        config([
            'app.url' => 'https://api.hub.test', 'hub.billing.card_gateway.driver' => 'mercadopago', 'hub.billing.card_gateway.portal_url' => 'https://portal.hub.test',
            'hub.billing.card_gateway.mercadopago.access_token' => 'TEST-token-only', 'hub.billing.card_gateway.mercadopago.webhook_secret' => 'whsec-test-only',
            'hub.billing.card_gateway.mercadopago.sandbox' => true, 'hub.billing.card_gateway.mercadopago.currencies' => 'PEN',
        ]);
        $this->app->forgetScopedInstances();
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            $link = ['init_point' => 'https://www.mercadopago.com.pe/x', 'sandbox_init_point' => 'https://sandbox.mercadopago.com.pe/x'];

            return match (true) {
                preg_match('#/checkout/preferences/[^/?]+$#', $r->url()) === 1 => Http::response(['id' => 'pref'] + $link),
                str_ends_with($r->url(), '/checkout/preferences') => Http::response(['id' => 'pref-'.(++$this->prefs)] + $link, 201),
                str_contains($r->url(), '/v1/payments/search') => Http::response(['results' => array_values(array_filter($this->mp, fn (array $p): bool => $p['external_reference'] === $r->data()['external_reference']))]),
                preg_match('#/v1/payments/(\d+)$#', $r->url(), $m) === 1 && isset($this->mp[$m[1]]) => Http::response($this->mp[$m[1]]),
                default => Http::response(['message' => 'nf'], 404),
            };
        });
    }

    /** Paga el último intento abierto, como lo haría el cliente en Mercado Pago. */
    protected function payLast(string $id, string $status = 'approved'): void
    {
        $c = DB::table('payment_checkouts')->orderByDesc('created_at')->orderByDesc('id')->first();
        $this->mp[$id] = ['id' => (int) $id, 'status' => $status, 'status_detail' => 'x', 'external_reference' => 'inv:'.trim((string) $c->invoice_ids, '{}').':chk:'.$c->id,
            'transaction_amount' => (int) $c->amount_minor / 100, 'currency_id' => 'PEN', 'fee_details' => []];
        $this->notifyPayment($id);
    }

    protected function notifyPayment(string $id): void
    {
        $ts = (int) (microtime(true) * 1000);
        $rid = 'req-'.$id.'-'.$ts;
        $sig = hash_hmac('sha256', "id:{$id};request-id:{$rid};ts:{$ts};", 'whsec-test-only');
        $this->postJson("/api/v1/webhooks/mercadopago?data.id={$id}&type=payment".($this->mpAccount === '' ? '' : '&mp_account='.$this->mpAccount), ['id' => (int) ($ts.substr($id, -3)), 'action' => 'payment.updated', 'type' => 'payment', 'api_version' => 'v1', 'data' => ['id' => $id], 'live_mode' => false],
            ['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $rid])->assertOk();
    }
}
