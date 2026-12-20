<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Contrato con el que otros módulos (Work, al aceptar un hito de proyecto a medida, RN-WRK-003) piden a
 * Billing un comprobante de cargo único sin importar sus modelos. Billing decide la marca, el tipo
 * (factura o boleta), el IGV y la numeración (`hub_take_document_number()` con bloqueo de serie).
 */
interface MilestoneInvoicer
{
    /**
     * Emite el comprobante de un cargo único. Idempotente por `reference_id`: si ya existe el comprobante de esa
     * referencia lo devuelve sin emitir otro. Corre dentro de la transacción del llamador: si la emisión falla
     * (p. ej. sin serie activa) el llamador revierte su propio cambio.
     *
     * @param array{customer_id: string, currency: string, description: string, amount_minor: int, reference_id: string} $charge
     * @return array{invoice_id: string, created: bool}
     */
    public function invoiceOneTimeCharge(array $charge): array;
}
