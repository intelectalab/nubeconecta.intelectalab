<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentSettlementLine;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Concilia la liquidación de la pasarela de pagos contra los pagos registrados.
 *
 * Importa un CSV de settlement (una fila por transacción: fecha, tipo, id externo,
 * bruto, comisión, moneda, referencia) a `payment_settlement_lines` de forma
 * idempotente (único por organización+método+id externo+tipo) y, para los cobros,
 * los empareja con `payments` por el id externo de la transacción. Un cobro cuyo
 * bruto no coincide con el importe del pago queda marcado como `difference` para
 * que finanzas lo revise; los que no tienen pago quedan `unmatched`.
 *
 * El neto se recalcula como bruto − comisión (lo que impone el esquema), así que
 * un neto mal escrito en el CSV no rompe la importación.
 */
final class SettlementReconciliationService
{
    /** Alias aceptados de encabezado → clave canónica. */
    private const HEADER_ALIASES = [
        'fecha' => 'date', 'date' => 'date', 'settlement_date' => 'date', 'fecha_liquidacion' => 'date',
        'tipo' => 'type', 'type' => 'type', 'transaction_type' => 'type',
        'external_id' => 'external_id', 'id' => 'external_id', 'id_externo' => 'external_id', 'transaccion' => 'external_id',
        'bruto' => 'gross', 'gross' => 'gross', 'monto' => 'gross', 'importe' => 'gross',
        'comision' => 'fee', 'fee' => 'fee', 'comision_minor' => 'fee',
        'moneda' => 'currency', 'currency' => 'currency',
        'referencia' => 'reference', 'reference' => 'reference', 'payout_reference' => 'reference', 'abono' => 'reference',
    ];

    /** Alias de tipo de transacción. */
    private const TYPE_ALIASES = [
        'charge' => 'charge', 'cobro' => 'charge', 'venta' => 'charge', 'pago' => 'charge',
        'refund' => 'refund', 'reembolso' => 'refund', 'devolucion' => 'refund',
        'chargeback' => 'chargeback', 'contracargo' => 'chargeback', 'contra_cargo' => 'chargeback',
        'adjustment' => 'adjustment', 'ajuste' => 'adjustment',
    ];

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{imported:int, duplicated:int, matched:int, difference:int, unmatched:int, errors:list<string>}
     */
    public function importCsv(string $paymentMethodId, string $csv): array
    {
        $org = $this->organization->id();
        $rows = $this->parseCsv($csv);
        if ($rows === []) {
            throw new ProblemException(422, 'empty_csv', 'El archivo no tiene filas de liquidación.');
        }

        $summary = ['imported' => 0, 'duplicated' => 0, 'matched' => 0, 'difference' => 0, 'unmatched' => 0, 'errors' => []];

        DB::transaction(function () use ($org, $paymentMethodId, $rows, &$summary): void {
            foreach ($rows as $i => $row) {
                try {
                    $line = $this->normalizeRow($row);
                } catch (\InvalidArgumentException $e) {
                    $summary['errors'][] = 'Fila '.($i + 2).': '.$e->getMessage();

                    continue;
                }

                $match = $this->matchCharge($org, $paymentMethodId, $line);

                $inserted = DB::table('payment_settlement_lines')->insertOrIgnore([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'organization_id' => $org,
                    'payment_method_id' => $paymentMethodId,
                    'settlement_date' => $line['date'],
                    'transaction_type' => $line['type'],
                    'external_id' => $line['external_id'],
                    'gross_minor' => $line['gross_minor'],
                    'fee_minor' => $line['fee_minor'],
                    'net_minor' => $line['gross_minor'] - $line['fee_minor'],
                    'currency' => $line['currency'],
                    'payout_reference' => $line['reference'],
                    'matched_payment_id' => $match['payment_id'],
                    'status' => $match['status'],
                ]);

                if ($inserted === 0) {
                    $summary['duplicated']++;

                    continue;
                }
                $summary['imported']++;
                $summary[$match['status']]++; // matched | difference | unmatched
            }
        });

        $this->audit->record('billing.settlement.imported', 'payment_method', $paymentMethodId, null, [
            'imported' => $summary['imported'], 'matched' => $summary['matched'],
            'difference' => $summary['difference'], 'unmatched' => $summary['unmatched'],
        ]);

        return $summary;
    }

    /**
     * Empareja un cobro con un pago por id externo (mismo método). Devuelve el
     * pago y el estado resultante; los reembolsos/contracargos/ajustes se dejan
     * sin emparejar (visibles para revisión manual de finanzas).
     *
     * @param array{type:string, external_id:string, gross_minor:int, currency:string} $line
     * @return array{payment_id:?string, status:string}
     */
    private function matchCharge(string $org, string $paymentMethodId, array $line): array
    {
        if ($line['type'] !== 'charge') {
            return ['payment_id' => null, 'status' => 'unmatched'];
        }

        // Solo cuadra con un pago VIGENTE y de la MISMA moneda: un pago rechazado,
        // reembolsado o con contracargo ya no representa un ingreso, y un pago en otra
        // moneda con el mismo id externo no es el mismo cobro (D4). Si no hay uno así,
        // la línea queda `unmatched` para que finanzas la revise.
        $payment = Payment::query()
            ->where('organization_id', $org)
            ->where('payment_method_id', $paymentMethodId)
            ->where('external_id', $line['external_id'])
            ->whereIn('status', ['reported', 'validated'])
            ->where('currency', $line['currency'])
            ->first();

        if ($payment === null) {
            return ['payment_id' => null, 'status' => 'unmatched'];
        }

        $status = (int) $payment->amount_minor === $line['gross_minor'] ? 'matched' : 'difference';

        return ['payment_id' => $payment->id, 'status' => $status];
    }

    /**
     * @param array<string,string> $row
     * @return array{date:string, type:string, external_id:string, gross_minor:int, fee_minor:int, currency:string, reference:?string}
     */
    private function normalizeRow(array $row): array
    {
        $date = trim($row['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new \InvalidArgumentException('fecha inválida (use AAAA-MM-DD)');
        }

        $rawType = strtolower(trim($row['type'] ?? ''));
        $type = self::TYPE_ALIASES[$rawType] ?? null;
        if ($type === null) {
            throw new \InvalidArgumentException("tipo desconocido «{$rawType}»");
        }

        $externalId = trim($row['external_id'] ?? '');
        if ($externalId === '') {
            throw new \InvalidArgumentException('falta el id externo de la transacción');
        }

        $currency = strtoupper(trim($row['currency'] ?? ''));
        if (! in_array($currency, ['PEN', 'USD'], true)) {
            throw new \InvalidArgumentException('moneda inválida (PEN o USD)');
        }

        $gross = $this->toMinor($row['gross'] ?? '');
        $fee = abs($this->toMinor($row['fee'] ?? '0'));
        $reference = trim($row['reference'] ?? '');

        return [
            'date' => $date,
            'type' => $type,
            'external_id' => mb_substr($externalId, 0, 200),
            'gross_minor' => $gross,
            'fee_minor' => $fee,
            'currency' => $currency,
            'reference' => $reference !== '' ? mb_substr($reference, 0, 200) : null,
        ];
    }

    /**
     * Convierte un importe a céntimos con aritmética de cadena (nunca float), distinguiendo
     * el separador de miles del decimal (D3). Acepta «450.00», «-12,50», «1,250.75»
     * (US: coma de miles, punto decimal), «1.250,75» (coma decimal) y «1,250» (mil
     * doscientos cincuenta, sin decimales, que antes se leía como 1.25).
     *
     * Reglas: si aparecen los dos separadores, el que esté más a la derecha es el decimal
     * y el otro es de miles. Si solo hay uno, es de miles cuando se repite o cuando va
     * seguido de exactamente 3 dígitos (grupo de millar); en otro caso es decimal.
     */
    private function toMinor(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            throw new \InvalidArgumentException('importe vacío');
        }
        $negative = str_starts_with($value, '-');
        $clean = preg_replace('/[^\d.,]/', '', $value) ?? '';
        if (preg_match('/\d/', $clean) !== 1) {
            throw new \InvalidArgumentException("importe inválido «{$value}»");
        }

        $hasDot = str_contains($clean, '.');
        $hasComma = str_contains($clean, ',');
        if ($hasDot && $hasComma) {
            $decimalSep = strrpos($clean, '.') > strrpos($clean, ',') ? '.' : ',';
        } elseif ($hasDot || $hasComma) {
            $sep = $hasDot ? '.' : ',';
            $after = strlen($clean) - strrpos($clean, $sep) - 1;
            $decimalSep = (substr_count($clean, $sep) === 1 && $after !== 3) ? $sep : null;
        } else {
            $decimalSep = null;
        }

        if ($decimalSep === null) {
            $intPart = preg_replace('/\D/', '', $clean) ?? '';
            $decPart = '';
        } else {
            $clean = str_replace($decimalSep === '.' ? ',' : '.', '', $clean);
            [$intPart, $decPart] = array_pad(explode($decimalSep, $clean, 2), 2, '');
            $intPart = preg_replace('/\D/', '', $intPart) ?? '';
            $decPart = preg_replace('/\D/', '', $decPart) ?? '';
        }

        $intPart = $intPart === '' ? '0' : $intPart;
        $decPart = substr(str_pad($decPart, 2, '0'), 0, 2); // exactamente 2 decimales, sin float
        $minor = (int) $intPart * 100 + (int) $decPart;

        return $negative ? -$minor : $minor;
    }

    /**
     * @return list<array<string,string>> filas con claves canónicas
     */
    private function parseCsv(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv; // BOM
        $lines = preg_split('/\r\n|\r|\n/', trim($csv)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        $header = str_getcsv(array_shift($lines));
        $map = [];
        foreach ($header as $idx => $name) {
            $key = self::HEADER_ALIASES[strtolower(trim((string) $name))] ?? null;
            if ($key !== null) {
                $map[$idx] = $key;
            }
        }
        foreach (['date', 'type', 'external_id', 'gross', 'currency'] as $required) {
            if (! in_array($required, $map, true)) {
                throw new ProblemException(422, 'bad_csv_header', "Falta la columna «{$required}» en el encabezado del CSV.");
            }
        }

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line);
            $row = [];
            foreach ($map as $idx => $key) {
                $row[$key] = (string) ($cells[$idx] ?? '');
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
