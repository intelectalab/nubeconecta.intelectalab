<?php

declare(strict_types=1);

namespace App\Modules\Services\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\Subscription;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * InvoicePaid → "renueva servicios" (docs/03 §3): por cada línea `service` con
 * suscripción, el vencimiento comercial del servicio avanza al día siguiente
 * del periodo pagado (nunca retrocede). Así el panel y el portal muestran
 * hasta cuándo está pagado.
 */
final class AdvanceCommercialDueDate
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(InvoicePaid $event): void
    {
        $lines = DB::table('invoice_items')->where('invoice_id', $event->invoiceId)->where('kind', 'service')
            ->whereNotNull('subscription_id')->whereNotNull('service_id')->whereNotNull('period_end')->get(['service_id', 'subscription_id', 'period_start', 'period_end']);
        foreach ($lines as $line) {
            $paidUntil = now()->parse((string) $line->period_end)->addDay()->toDateString();
            DB::transaction(function () use ($line, $paidUntil, $event): void {
                $service = Service::query()->lockForUpdate()->find($line->service_id);
                // Renovación adelantada (RN-SRV-035): ese periodo ya no se vuelve a facturar. En la normal la fecha ya avanzó al facturarla.
                $sub = Subscription::query()->lockForUpdate()->find($line->subscription_id);
                if ($sub !== null && $line->period_start !== null && $sub->next_invoice_date->toDateString() === (string) $line->period_start) {
                    $sub->forceFill(['next_invoice_date' => $paidUntil])->save();
                }
                if ($service === null || ($service->commercial_due_date !== null && $service->commercial_due_date->toDateString() >= $paidUntil)) {
                    return;
                }
                $before = $service->only(['commercial_due_date']);
                $service->forceFill(['commercial_due_date' => $paidUntil])->save();
                $this->audit->record('service.renewed', 'service', $service->id, $before, $service->only(['commercial_due_date']), ['invoice_id' => $event->invoiceId], $service->customer_id);
            });
        }
    }
}
