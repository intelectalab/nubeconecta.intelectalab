<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Events\PaymentRefunded;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\NoteService;
use App\Modules\Billing\Support\NoteReasons;
use App\Shared\Http\Problem\ProblemException;

/**
 * PaymentRefunded → emite la nota de crédito SUNAT por «Devolución total»
 * (Catálogo 09, motivo 06) sobre cada comprobante fiscal que saldaba el pago
 * reembolsado. Cierra el remate de RefundService (la nota dejaba de emitirse).
 *
 * Es defensivo: omite los comprobantes que no son facturas/boletas corregibles
 * o que ya tienen una nota de crédito vigente (evita duplicar si el evento se
 * reintenta), sin romper el reembolso ya consumado. Se ejecuta tras el commit
 * del reembolso, dentro de la misma petición (hay contexto de organización).
 */
final class IssueCreditNoteOnRefund
{
    public function __construct(private readonly NoteService $notes) {}

    public function handle(PaymentRefunded $event): void
    {
        $payment = Payment::query()->with('allocations')->find($event->paymentId);
        if ($payment === null) {
            return;
        }

        $invoiceIds = $payment->allocations->pluck('invoice_id')->unique()->all();
        foreach (Invoice::query()->whereIn('id', $invoiceIds)->get() as $invoice) {
            if (! in_array($invoice->type, ['invoice', 'receipt'], true)) {
                continue;
            }
            $alreadyCredited = Invoice::query()
                ->where('references_invoice_id', $invoice->id)
                ->where('type', 'credit_note')
                ->where('status', '!=', 'void')
                ->exists();
            if ($alreadyCredited) {
                continue;
            }

            try {
                $this->notes->create('credit_note', $invoice->id, [
                    'reason_code' => '06',
                    'reason' => NoteReasons::CREDIT['06'].' (pago reembolsado).',
                ]);
            } catch (ProblemException $e) {
                // El comprobante no admite nota de crédito total (borrador, ya anulado o
                // acreditado, rechazado en SUNAT, o la emisora sin serie de nota de crédito):
                // se omite sin romper el reembolso ya consumado.
                report($e);
            }
        }
    }
}
