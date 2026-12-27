<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\EInvoiceService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** IssueEInvoices de M-BIL §9 (cola `billing`, 5 reintentos según docs/08 §21): envía un comprobante emitido a su proveedor. */
final class SubmitEInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $invoiceId) {}

    public function handle(EInvoiceService $einvoices, EInvoiceConnector $connector, CurrentOrganization $organization): void
    {
        $owner = Platform::crossOrg(fn () => Invoice::withoutGlobalScope('organization')->whereKey($this->invoiceId)->value('organization_id'));
        if ($owner === null) {
            return;
        }
        $organization->set((string) $owner);
        if ($einvoices->submit($this->invoiceId, $connector) !== 'error') {
            return;
        }
        // Antes el trabajo terminaba aquí y el comprobante quedaba pendiente para siempre.
        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 3600);

            return;
        }
        $invoice = Invoice::query()->find($this->invoiceId);
        if ($invoice !== null) {
            $einvoices->notifyFinance($invoice, 'einvoice_failed', "No se pudo enviar {$invoice->fullNumber()} a SUNAT", (string) ($invoice->custom['einvoice']['message'] ?? 'Revise la conexión con su proveedor.'));
        }
    }
}
