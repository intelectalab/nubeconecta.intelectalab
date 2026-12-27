<?php

declare(strict_types=1);

namespace App\Modules\Billing\Connectors;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Support\Decimal;
use App\Shared\Http\OutboundUrlGuard;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * SaaS de facturación propio (en desarrollo). Habla el contrato REST que define
 * NubeConecta en docs/16-contrato-facturador-propio.md; el SaaS lo implementa:
 *
 *   POST {base}/v1/documents                        emitir (Idempotency-Key)
 *   GET  {base}/v1/documents/{RUC}-{tipo}-{serie}-{número}
 *   POST {base}/v1/documents/{…}/void               comunicar la baja
 *   GET  {base}/v1/ping                             probar la conexión
 */
final class OwnEInvoiceConnector implements EInvoiceConnector
{
    public const NAME = 'own_einvoice';

    /** Códigos SUNAT del catálogo 01. */
    private const DOC_TYPE = ['invoice' => '01', 'receipt' => '03', 'credit_note' => '07', 'debit_note' => '08'];

    public function __construct(private readonly string $baseUrl, #[\SensitiveParameter] private readonly string $apiKey, private readonly string $ruc, private readonly OutboundUrlGuard $guard, private readonly int $timeout = 30) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function submit(array $document, string $idempotencyKey): array
    {
        return $this->call('POST', '/v1/documents', $this->payload($document), $idempotencyKey);
    }

    public function void(string $reference, string $reason, string $idempotencyKey, array $document = []): array
    {
        return $this->call('POST', '/v1/documents/'.$this->id($document).'/void', ['reason' => $reason], $idempotencyKey);
    }

    public function status(array $document, string $operation = 'issue', ?string $reference = null): array
    {
        return $this->call('GET', '/v1/documents/'.$this->id($document).($operation === 'void' ? '/void' : ''));
    }

    /** @return array{ok: bool, capabilities?: list<string>, version?: string, count?: null, error?: string} */
    public function testConnection(): array
    {
        [$status, $body] = $this->http('GET', '/v1/ping');
        if ($status !== 200 || ! is_array($body)) {
            return ['ok' => false, 'error' => in_array($status, [401, 403], true) ? 'La clave de acceso no es válida.' : 'No se pudo conectar con el sistema de facturación.'];
        }
        if ((string) ($body['issuer_tax_id'] ?? '') !== $this->ruc) {
            return ['ok' => false, 'error' => 'La clave pertenece a otro RUC.'];
        }

        return ['ok' => true, 'version' => mb_substr((string) ($body['version'] ?? 'v1'), 0, 60), 'capabilities' => ['emitir', 'consultar', 'dar de baja'], 'count' => null];
    }

    private function id(array $d): string
    {
        return $this->ruc.'-'.(self::DOC_TYPE[$d['type'] ?? 'invoice'] ?? '01').'-'.rawurlencode((string) ($d['series'] ?? '')).'-'.(int) ($d['number'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function payload(array $d): array
    {
        $reference = $d['reference'] ?? null;

        return [
            'id' => $this->id($d),
            'type' => self::DOC_TYPE[$d['type']] ?? '01', 'series' => $d['series'], 'number' => (int) $d['number'],
            'issue_date' => $d['issue_date'], 'due_date' => $d['due_date'], 'currency' => $d['currency'], 'operation' => $d['tax_treatment'] === 'export' ? 'export' : 'domestic',
            'issuer' => ['tax_id' => $d['issuer']['tax_id'], 'legal_name' => $d['issuer']['legal_name'], 'address' => $d['issuer']['address']],
            'customer' => ['tax_id_type' => $d['customer']['tax_id_type'], 'tax_id' => $d['customer']['tax_id'], 'legal_name' => $d['customer']['legal_name'], 'address' => $d['customer']['address']],
            'items' => array_map(fn (array $l): array => [
                'description' => $l['description'], 'unit' => 'ZZ', 'quantity' => (string) $l['quantity'],
                'unit_value' => Decimal::unit((int) $l['subtotal_minor'], (string) $l['quantity']),
                'subtotal' => Decimal::fromMinor((int) $l['subtotal_minor']), 'tax' => Decimal::fromMinor((int) $l['tax_minor']), 'total' => Decimal::fromMinor((int) $l['total_minor']),
                'tax_affectation' => $d['tax_treatment'] === 'export' ? '40' : ((int) $l['tax_minor'] > 0 ? '10' : '30'),
            ], array_values((array) $d['items'])),
            'totals' => ['taxable' => Decimal::fromMinor((int) $d['taxable_minor']), 'unaffected' => Decimal::fromMinor((int) $d['unaffected_minor']), 'tax' => Decimal::fromMinor((int) $d['tax_minor']), 'total' => Decimal::fromMinor((int) $d['total_minor'])],
            'tax_rate_percent' => $d['tax_rate_percent'],
            'modifies' => $reference === null ? null : ['type' => self::DOC_TYPE[$reference['type'] ?? 'invoice'] ?? '01', 'full_number' => $reference['full_number'], 'issue_date' => $reference['issue_date'], 'reason_code' => $reference['reason_code'], 'reason' => $reference['reason']],
        ];
    }

    /** @return array<string, mixed> */
    private function call(string $method, string $path, array $payload = [], ?string $key = null): array
    {
        [$http, $body] = $this->http($method, $path, $payload, $key);
        if ($http === 404 && $method === 'GET') {
            return $this->result('not_found', '404', 'El sistema de facturación no tiene este comprobante.');
        }
        if ($http === null || ! is_array($body) || in_array($http, [401, 403, 408, 429], true) || $http >= 500) {
            return $this->result('error', $http === null ? null : 'HTTP-'.$http, $http === null ? 'No se pudo confirmar el envío. Se consultará antes de volver a enviarlo.' : 'El sistema de facturación no pudo procesar la solicitud (HTTP '.$http.').');
        }
        $message = mb_substr(trim((string) ($body['message'] ?? '')), 0, 500);
        if ($http >= 400) {
            return $this->result('rejected', (string) ($body['code'] ?? 'HTTP-'.$http), $message !== '' ? $message : 'El sistema de facturación rechazó los datos.');
        }
        $status = in_array($body['status'] ?? null, ['accepted', 'pending', 'rejected'], true) ? (string) $body['status'] : 'error';
        $files = [];
        foreach (['xml', 'cdr', 'pdf'] as $kind) {
            $url = (string) ($body['files'][$kind] ?? '');
            $files[$kind] = str_starts_with($url, 'https://') ? $url : null;
        }

        return $this->result($status, isset($body['code']) ? (string) $body['code'] : null, $message !== '' ? $message : $status, [
            'reference' => (string) ($body['reference'] ?? '') ?: null, 'files' => $files,
            'cdr' => $status === 'accepted' ? ['response_code' => (string) ($body['code'] ?? '0'), 'description' => $message, 'hash' => $body['hash'] ?? null] : null,
        ]);
    }

    /** @return array{0: ?int, 1: mixed} */
    private function http(string $method, string $path, array $payload = [], ?string $key = null): array
    {
        $url = rtrim($this->baseUrl, '/').$path;
        try {
            if (! str_starts_with($url, 'https://') && ! $this->guard->allowsPrivateTargets()) {
                return [null, null];
            }
            $options = ['allow_redirects' => false];
            if (($pins = $this->guard->pins($url, $this->guard->check($url))) !== []) {
                $options['curl'] = [CURLOPT_RESOLVE => $pins];
            }
            $request = Http::withOptions($options)->timeout($this->timeout)->connectTimeout(10)->acceptJson()->withToken($this->apiKey);
            if ($key !== null) {
                $request = $request->withHeaders(['Idempotency-Key' => $key]);
            }
            $response = $method === 'GET' ? $request->get($url) : $request->post($url, $payload);

            return [$response->status(), $response->json()];
        } catch (Throwable) {
            return [null, null];
        }
    }

    /** @param array<string, mixed> $extra */
    private function result(string $status, ?string $code, string $message, array $extra = []): array
    {
        return $extra + ['status' => $status, 'provider' => self::NAME, 'reference' => null, 'code' => $code, 'message' => $message, 'cdr' => null, 'simulated' => false, 'files' => []];
    }
}
