<?php

declare(strict_types=1);

namespace App\Modules\Services\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Services\ServiceLifecycle;
use App\Modules\Settings\Services\SettingsResolver;
use Illuminate\Support\Facades\DB;

/**
 * InvoicePaid → reactiva los servicios que la COBRANZA suspendió (RN-SRV-006). No toca los que
 * suspendió una persona, ni los que todavía tienen otro comprobante vencido con saldo.
 */
final class ReactivateServicesOnPayment
{
    public function __construct(private readonly ServiceLifecycle $lifecycle, private readonly SettingsResolver $settings) {}

    public function handle(InvoicePaid $event): void
    {
        $ids = DB::table('invoice_items')->where('invoice_id', $event->invoiceId)->whereNotNull('service_id')->distinct()->pluck('service_id')->all();
        if ($ids === []) {
            return;
        }
        foreach (Service::query()->whereIn('id', $ids)->where('status', 'suspended')->get() as $service) {
            if (! $this->suspendedByDunning($service) || $this->hasOtherOverdue($service, $event->invoiceId)) {
                continue;
            }
            if (! (bool) $this->settings->get('services.reactivation.auto_on_payment', ['customer' => $service->customer_id, 'product' => $service->product_id, 'brand' => $service->brand_id])) {
                continue;
            }
            try {
                $this->lifecycle->transition($service, 'reactivate', 'Reactivación automática: se pagó el comprobante pendiente.', null, 'payment');
            } catch (\Throwable $e) {
                report($e); // El pago ya está registrado: un fallo aquí no debe deshacerlo.
            }
        }
    }

    private function suspendedByDunning(Service $service): bool
    {
        return DB::table('service_status_history')->where('service_id', $service->id)->where('to_status', 'suspended')
            ->orderByDesc('occurred_at')->orderByDesc('id')->value('trigger_source') === 'dunning';
    }

    private function hasOtherOverdue(Service $service, string $paidInvoiceId): bool
    {
        return DB::table('invoices as i')->join('invoice_items as l', 'l.invoice_id', '=', 'i.id')
            ->where('l.service_id', $service->id)->where('i.id', '<>', $paidInvoiceId)
            ->whereIn('i.status', ['issued', 'partially_paid', 'overdue'])->where('i.balance_minor', '>', 0)
            ->whereNotNull('i.due_date')->where('i.due_date', '<', now()->toDateString())->exists();
    }
}
