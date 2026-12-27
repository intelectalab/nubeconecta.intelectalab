<?php

declare(strict_types=1);

namespace App\Modules\Billing\Connectors;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Support\Decimal;
use App\Shared\Http\OutboundUrlGuard;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Nubefact (PSE), API JSON: una sola RUTA por cuenta, con la operación en el campo
 * `operacion`, y la cabecera `Authorization: Token token="…"`. Nubefact genera el XML,
 * lo firma y lo envía a SUNAT. Las credenciales salen de la Bóveda (docs/08 §21).
 *
 * Repetir un envío no duplica: el código 23 («ya existe») se resuelve consultando.
 */
final class NubefactConnector implements EInvoiceConnector
{
    public const NAME = 'nubefact';

    private const DOC_TYPE = ['invoice' => 1, 'receipt' => 2, 'credit_note' => 3, 'debit_note' => 4];

    private const TAX_ID_TYPE = ['ruc' => '6', 'dni' => '1', 'ce' => '4', 'passport' => '7', 'foreign_tax_id' => '0', 'other' => '0'];

    /** Problemas de la cuenta o del servicio: no dicen nada del comprobante. */
    private const ACCOUNT_CODES = ['10', '11', '12', '40', '50', '51'];

    public function __construct(private readonly string $url, #[\SensitiveParameter] private readonly string $token, private readonly OutboundUrlGuard $guard, private readonly int $timeout = 30) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function submit(array $document, string $idempotencyKey): array
    {
        $result = $this->call($this->payload($document, $idempotencyKey));

        return $result['code'] === '23' ? $this->status($document) : $result;
    }

    public function void(string $reference, string $reason, string $idempotencyKey, array $document = []): array
    {
        return $this->call(['operacion' => 'generar_anulacion'] + $this->key($document) + ['motivo' => mb_substr($reason, 0, 100), 'codigo_unico' => '']);
    }

    public function status(array $document, string $operation = 'issue', ?string $reference = null): array
    {
        $result = $this->call(['operacion' => $operation === 'void' ? 'consultar_anulacion' : 'consultar_comprobante'] + $this->key($document));

        return $result['code'] === '24' ? ['status' => 'not_found'] + $result : $result;
    }

    /**
     * Prueba de solo lectura: consulta un comprobante que no existe. «No existe» confirma ruta y token.
     *
     * @return array{ok: bool, capabilities?: list<string>, version?: string, count?: null, error?: string}
     */
    public function testConnection(): array
    {
        $result = $this->status(['type' => 'invoice', 'series' => 'F999', 'number' => 99999999]);
        if ($result['status'] === 'error') {
            return ['ok' => false, 'error' => $result['message']];
        }

        return ['ok' => true, 'version' => 'Nubefact · API JSON', 'capabilities' => ['emitir', 'consultar', 'dar de baja'], 'count' => null];
    }

    /** @return array<string, mixed> */
    private function key(array $document): array
    {
        return ['tipo_de_comprobante' => self::DOC_TYPE[$document['type'] ?? 'invoice'] ?? 1, 'serie' => (string) ($document['series'] ?? ''), 'numero' => (int) ($document['number'] ?? 0)];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function payload(array $d, string $idempotencyKey): array
    {
        $export = ($d['tax_treatment'] ?? 'taxed') === 'export';
        $customer = (array) $d['customer'];
        $hasTaxId = trim((string) ($customer['tax_id'] ?? '')) !== '';
        $reference = $d['reference'] ?? null;
        $reasonCode = $reference === null ? '' : (int) ($reference['reason_code'] ?? 0);
        [$refSeries, $refNumber] = array_pad(explode('-', (string) ($reference['full_number'] ?? ''), 2), 2, '');
        $taxable = (int) $d['taxable_minor'];
        $unaffected = (int) $d['unaffected_minor'];

        return ['operacion' => 'generar_comprobante'] + $this->key($d) + [
            'sunat_transaction' => $export ? 2 : 1,
            'cliente_tipo_de_documento' => $hasTaxId ? (self::TAX_ID_TYPE[$customer['tax_id_type'] ?? 'other'] ?? '0') : '-',
            'cliente_numero_de_documento' => $hasTaxId ? (string) $customer['tax_id'] : '-',
            'cliente_denominacion' => mb_substr((string) $customer['legal_name'], 0, 100),
            'cliente_direccion' => mb_substr((string) ($customer['address'] ?? ''), 0, 100),
            'cliente_email' => '',
            'fecha_de_emision' => self::date($d['issue_date'] ?? null),
            'fecha_de_vencimiento' => $reference === null ? self::date($d['due_date'] ?? null) : '',
            'moneda' => $d['currency'] === 'USD' ? 2 : 1,
            'porcentaje_de_igv' => Decimal::scale((string) ($d['tax_rate_percent'] ?? '0'), 2),
            'total_gravada' => $taxable > 0 ? Decimal::fromMinor($taxable) : '',
            'total_inafecta' => $unaffected > 0 ? Decimal::fromMinor($unaffected) : '',
            'total_igv' => Decimal::fromMinor((int) $d['tax_minor']),
            'total' => Decimal::fromMinor((int) $d['total_minor']),
            'detraccion' => false,
            'documento_que_se_modifica_tipo' => $reference === null ? '' : (self::DOC_TYPE[$reference['type'] ?? 'invoice'] ?? 1),
            'documento_que_se_modifica_serie' => $refSeries,
            'documento_que_se_modifica_numero' => $refNumber === '' ? '' : (int) $refNumber,
            'tipo_de_nota_de_credito' => $d['type'] === 'credit_note' ? $reasonCode : '',
            'tipo_de_nota_de_debito' => $d['type'] === 'debit_note' ? $reasonCode : '',
            'enviar_automaticamente_a_la_sunat' => true,
            'enviar_automaticamente_al_cliente' => false,
            'codigo_unico' => $idempotencyKey,
            'items' => array_map(function (array $line) use ($export): array {
                $quantity = (string) $line['quantity'];

                return [
                    'unidad_de_medida' => 'ZZ', // servicios
                    'codigo' => '',
                    'descripcion' => mb_substr((string) $line['description'], 0, 250),
                    'cantidad' => $quantity,
                    'valor_unitario' => Decimal::unit((int) $line['subtotal_minor'], $quantity),
                    'precio_unitario' => Decimal::unit((int) $line['total_minor'], $quantity),
                    'descuento' => '',
                    'subtotal' => Decimal::fromMinor((int) $line['subtotal_minor']),
                    'tipo_de_igv' => $export ? 16 : ((int) $line['tax_minor'] > 0 ? 1 : 9),
                    'igv' => Decimal::fromMinor((int) $line['tax_minor']),
                    'total' => Decimal::fromMinor((int) $line['total_minor']),
                    'anticipo_regularizacion' => false,
                ];
            }, array_values((array) $d['items'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function call(array $payload): array
    {
        try {
            $options = ['allow_redirects' => false];
            if (($pins = $this->guard->pins($this->url, $this->guard->check($this->url))) !== []) {
                $options['curl'] = [CURLOPT_RESOLVE => $pins];
            }
            $response = Http::withOptions($options)->timeout($this->timeout)->connectTimeout(10)->acceptJson()
                ->withHeaders(['Authorization' => 'Token token="'.$this->token.'"'])->post($this->url, $payload);
        } catch (Throwable) {
            return $this->result('error', null, 'No se pudo confirmar el envío con Nubefact. Se consultará antes de volver a enviarlo.');
        }
        $body = $response->json();
        if (! is_array($body)) {
            return $this->result('error', 'HTTP-'.$response->status(), 'Nubefact respondió algo inesperado (HTTP '.$response->status().').');
        }
        if (isset($body['errors']) && $body['errors'] !== '' && $body['errors'] !== []) {
            $code = (string) ($body['codigo'] ?? 'HTTP-'.$response->status());
            $message = is_array($body['errors']) ? implode(' ', array_map('strval', $body['errors'])) : (string) $body['errors'];
            $accountProblem = in_array($code, self::ACCOUNT_CODES, true) || in_array($response->status(), [401, 403, 429], true) || $response->serverError();

            return $this->result($accountProblem ? 'error' : 'rejected', $code, mb_substr($message, 0, 500));
        }
        if (! $response->successful()) {
            return $this->result('error', 'HTTP-'.$response->status(), 'Nubefact no pudo procesar la solicitud (HTTP '.$response->status().').');
        }

        $sunatCode = trim((string) ($body['sunat_responsecode'] ?? ''));
        $rejectedBySunat = ctype_digit($sunatCode) && (int) $sunatCode >= 2000 && (int) $sunatCode <= 3999;
        $status = match (true) {
            ($body['aceptada_por_sunat'] ?? null) === true => 'accepted',
            $rejectedBySunat => 'rejected',
            default => 'pending',
        };
        $message = trim(implode(' ', array_filter([(string) ($body['sunat_description'] ?? ''), (string) ($body['sunat_note'] ?? ''), (string) ($body['sunat_soap_error'] ?? '')])));
        $defaults = ['accepted' => 'Aceptado por SUNAT.', 'rejected' => 'SUNAT rechazó el comprobante.', 'pending' => 'Recibido por Nubefact; falta la respuesta de SUNAT.'];

        return $this->result($status, $sunatCode !== '' ? $sunatCode : null, mb_substr($message !== '' ? $message : $defaults[$status], 0, 500), [
            'reference' => (string) ($body['sunat_ticket_numero'] ?? '') ?: $payload['serie'].'-'.$payload['numero'],
            'cdr' => $status === 'accepted' ? ['response_code' => $sunatCode, 'description' => (string) ($body['sunat_description'] ?? ''), 'hash' => $body['codigo_hash'] ?? null] : null,
            'files' => ['xml' => self::link($body, 'xml'), 'cdr' => self::link($body, 'cdr'), 'pdf' => self::link($body, 'pdf')],
        ]);
    }

    /** @param array<string, mixed> $extra */
    private function result(string $status, ?string $code, string $message, array $extra = []): array
    {
        return $extra + ['status' => $status, 'provider' => self::NAME, 'reference' => null, 'code' => $code, 'message' => $message, 'cdr' => null, 'simulated' => false, 'files' => []];
    }

    /** @param array<string, mixed> $body */
    private static function link(array $body, string $kind): ?string
    {
        $url = trim((string) ($body['enlace_del_'.$kind] ?? ''));

        return str_starts_with($url, 'https://') ? $url : null;
    }

    private static function date(?string $iso): string
    {
        return $iso === null || $iso === '' ? '' : implode('-', array_reverse(explode('-', substr($iso, 0, 10))));
    }
}
