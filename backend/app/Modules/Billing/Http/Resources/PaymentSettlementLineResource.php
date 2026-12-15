<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\PaymentSettlementLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Línea de liquidación de la pasarela en el panel de conciliación.
 *
 * @property PaymentSettlementLine $resource
 */
class PaymentSettlementLineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $l = $this->resource;

        return [
            'id' => $l->id,
            'payment_method_id' => $l->payment_method_id,
            'settlement_date' => $l->settlement_date?->toDateString(),
            'transaction_type' => $l->transaction_type,
            'external_id' => $l->external_id,
            'gross_minor' => $l->gross_minor,
            'fee_minor' => $l->fee_minor,
            'net_minor' => $l->net_minor,
            'currency' => trim((string) $l->currency),
            'payout_reference' => $l->payout_reference,
            'status' => $l->status,
            'matched_payment_id' => $l->matched_payment_id,
            'created_at' => $l->created_at?->toIso8601String(),
            'version' => $l->version,
        ];
    }
}
