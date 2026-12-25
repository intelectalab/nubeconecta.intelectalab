<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Services\EInvoiceService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Consulta el estado real de un comprobante después de un aviso del proveedor. */
final class RefreshEInvoice implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $invoiceId, public readonly string $organizationId) {}

    public function handle(EInvoiceService $einvoices, EInvoiceConnector $connector, CurrentOrganization $organization): void
    {
        $organization->set($this->organizationId);
        $einvoices->refresh($this->invoiceId, $connector);
    }
}
