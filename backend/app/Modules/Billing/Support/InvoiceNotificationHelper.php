<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Models\Invoice;

/** Formato de dinero y detalle de líneas para los correos de facturación al cliente. */
final class InvoiceNotificationHelper
{
    /** "S/ 1,234.56" para PEN; "USD 1,234.56" para el resto. */
    public static function money(int $minor, ?string $currency): string
    {
        $code = trim((string) ($currency ?? 'PEN'));

        return ($code === 'PEN' ? 'S/ ' : $code.' ').number_format($minor / 100, 2);
    }

    /** "Hosting Business — S/ 120.00 · Dominio .pe — S/ 60.00"; nunca vacío. */
    public static function detalle(Invoice $invoice): string
    {
        $detalle = $invoice->items()->get()
            ->map(static function ($item) use ($invoice): string {
                $description = trim((string) $item->description);

                return ($description === '' ? 'Servicio' : $description).' — '.self::money((int) $item->total_minor, $invoice->currency);
            })
            ->implode(' · ');

        return $detalle === '' ? 'Servicio' : $detalle;
    }
}
