<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

/**
 * Catálogos SUNAT de motivos de nota: 09 (crédito) y 10 (débito). Son catálogos
 * fiscales oficiales, no valores de negocio. Los motivos de "total" (anulación
 * de la operación, devolución total) exigen acreditar el comprobante completo.
 */
final class NoteReasons
{
    /** @var array<string, string> */
    public const CREDIT = [
        '01' => 'Anulación de la operación',
        '02' => 'Anulación por error en el RUC',
        '03' => 'Corrección por error en la descripción',
        '04' => 'Descuento global',
        '05' => 'Descuento por ítem',
        '06' => 'Devolución total',
        '07' => 'Devolución por ítem',
        '08' => 'Bonificación',
        '09' => 'Disminución en el valor',
        '10' => 'Otros conceptos',
        '11' => 'Ajustes de operaciones de exportación',
        '12' => 'Ajustes afectos al IVAP',
        '13' => 'Corrección del monto neto pendiente de pago y/o fechas de vencimiento',
    ];

    /** @var array<string, string> */
    public const DEBIT = [
        '01' => 'Intereses por mora',
        '02' => 'Aumento en el valor',
        '03' => 'Penalidades u otros conceptos',
    ];

    /** Motivos de crédito que deben cubrir el total del comprobante. */
    public const CREDIT_TOTAL = ['01', '06'];

    /** @return array<string, string> */
    public static function for(string $type): array
    {
        return $type === 'credit_note' ? self::CREDIT : self::DEBIT;
    }
}
