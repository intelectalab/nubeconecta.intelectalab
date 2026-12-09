<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Resources\PaymentRefundResource;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\RefundService;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/v1/admin/payments/{id}/refunds (billing.refund.authorize + MFA reciente,
 * con Idempotency-Key): reembolso total de un cobro con tarjeta. Franja 1 — el
 * parcial, el manual y la nota de crédito quedan para la siguiente franja.
 */
final class RefundController
{
    public function __construct(private readonly RefundService $refunds) {}

    public function store(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'version' => ['sometimes', 'integer'],
        ]);
        $payment = Payment::query()->findOrFail($id);
        $refund = $this->refunds->authorize($payment, $data['reason'], isset($data['version']) ? (int) $data['version'] : null);

        if ($refund->status === 'failed') {
            throw new ProblemException(502, 'refund_failed', $refund->failure_reason ?? 'No se pudo completar el reembolso.', ['refund_id' => $refund->id]);
        }

        return (new PaymentRefundResource($refund))->response()->setStatusCode(201);
    }
}
