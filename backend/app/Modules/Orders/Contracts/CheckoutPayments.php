<?php

declare(strict_types=1);

namespace App\Modules\Orders\Contracts;

use App\Modules\Orders\Models\CheckoutSession;

/**
 * Cobro de una compra en línea confirmada (M-ORD, Tramo 3b). La implementación vive en el
 * orquestador de ventas en línea (WebConnector), que arma el borrador de factura con el total
 * CONGELADO de la sesión, arranca el pago con tarjeta (Mercado Pago Checkout Pro) y, al pagarse,
 * crea el pedido/servicios y cierra la sesión reusando el cumplimiento de autoservicio ya probado.
 * Orders depende solo de este contrato, nunca de Billing ni de WebConnector directamente.
 */
interface CheckoutPayments
{
    /** ¿Hay pasarela de tarjeta disponible para cobrar ahora? */
    public function enabled(): bool;

    /**
     * Arranca el cobro con tarjeta de la sesión: borrador de factura por el total congelado y
     * sesión de pago en la pasarela. Idempotente por `idempotencyKey` (reusa un borrador impago
     * de la misma sesión). Deja la compra en `awaiting_payment`.
     *
     * @return array{redirect_url: ?string, amount_minor: int, currency: string}
     */
    public function start(CheckoutSession $session, ?string $idempotencyKey, ?string $returnUrl = null): array;
}
