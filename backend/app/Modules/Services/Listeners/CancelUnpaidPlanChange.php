<?php

declare(strict_types=1);

namespace App\Modules\Services\Listeners;

use App\Modules\Billing\Events\InvoiceDiscarded;
use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Services\Services\ServiceRequestStore;

/** Nadie pagó el cambio de plan: la solicitud se cierra y el servicio sigue igual. */
final class CancelUnpaidPlanChange
{
    public function __construct(private readonly ServiceRequestStore $requests) {}

    public function handle(InvoiceDiscarded $event): void
    {
        $id = $event->custom['service_request_id'] ?? null;
        $request = $id === null ? null : ServiceRequest::query()->where('status', 'pending_payment')->find($id);
        if ($request !== null) {
            $this->requests->move($request, 'cancelled');
        }
    }
}
