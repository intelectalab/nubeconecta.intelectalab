<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Models\PaymentRefund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Reembolso en el panel. `status`: requested/processing/succeeded/failed.
 * `external_id` es el id del reembolso en la pasarela cuando queda succeeded.
 *
 * @property PaymentRefund $resource
 */
class PaymentRefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'id' => $r->id,
            'payment_id' => $r->payment_id,
            'amount_minor' => $r->amount_minor,
            'currency' => trim((string) $r->currency),
            'status' => $r->status,
            'reason' => $r->reason,
            'external_id' => $r->external_id,
            'failure_reason' => $r->failure_reason,
            'requested_by' => $r->requested_by,
            'authorized_by' => $r->authorized_by,
            'authorized_at' => $r->authorized_at?->toIso8601String(),
            'completed_at' => $r->completed_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'version' => $r->version,
        ];
    }
}
