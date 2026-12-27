<?php

declare(strict_types=1);

namespace App\Modules\Services\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Services\Services\PlanChangeService;

/** InvoicePaid → aplica el cambio de plan que esa factura pagó (RN-SRV-031). */
final class ApplyPaidPlanChange
{
    public function __construct(private readonly PlanChangeService $changes) {}

    public function handle(InvoicePaid $event): void
    {
        $this->changes->paid($event->invoiceId);
    }
}
