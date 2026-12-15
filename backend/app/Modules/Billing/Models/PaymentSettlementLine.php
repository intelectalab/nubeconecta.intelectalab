<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de liquidación de la pasarela de pagos (reporte de settlement): cada
 * transacción cobrada/reembolsada con su bruto, comisión real retenida y neto
 * abonado. Se concilia contra `payments` por el id externo de la transacción.
 *
 * @property string $transaction_type charge|refund|chargeback|adjustment
 * @property int $gross_minor
 * @property int $fee_minor
 * @property int $net_minor
 * @property string $status unmatched|matched|difference
 */
class PaymentSettlementLine extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'payment_settlement_lines';

    protected $fillable = [
        'payment_method_id', 'import_id', 'sync_run_id', 'settlement_date', 'transaction_type',
        'external_id', 'gross_minor', 'fee_minor', 'net_minor', 'currency', 'payout_reference',
        'matched_payment_id', 'bank_statement_line_id', 'status',
    ];

    protected $attributes = ['version' => 1, 'status' => 'unmatched', 'fee_minor' => 0];

    protected function casts(): array
    {
        return [
            'settlement_date' => 'date',
            'gross_minor' => 'integer',
            'fee_minor' => 'integer',
            'net_minor' => 'integer',
            'version' => 'integer',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'matched_payment_id');
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }
}
