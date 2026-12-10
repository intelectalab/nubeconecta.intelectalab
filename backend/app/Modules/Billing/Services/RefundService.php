<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\CardGatewayConnector;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\PaymentRefund;
use Throwable;

/**
 * Reembolsos (franja 1): autoriza y ejecuta el reembolso total de un cobro con
 * tarjeta contra la pasarela. La llamada de red queda FUERA de la transacción
 * (PaymentService abre la fila processing, luego se llama a la pasarela, luego
 * se cierra). Si la pasarela no responde, el reembolso queda `failed` con motivo.
 */
final class RefundService
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly CardGatewayConnector $gateway,
    ) {}

    public function authorize(Payment $payment, string $reason, ?int $version): PaymentRefund
    {
        $refund = $this->payments->openRefund($payment, $reason, $version);

        try {
            $result = $this->gateway->refund((string) $payment->external_id, $refund->amount_minor, 'refund:'.$refund->id);
        } catch (Throwable $e) {
            // La pasarela no respondió: dejamos el reembolso como fallido (con motivo) y propagamos el error de pasarela.
            $this->payments->settleRefund($refund, ['status' => 'failed', 'failure_reason' => 'No se pudo contactar con la pasarela para el reembolso.']);
            throw $e;
        }

        return $this->payments->settleRefund($refund, $result);
    }
}
