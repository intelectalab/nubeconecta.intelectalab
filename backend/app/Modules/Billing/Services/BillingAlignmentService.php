<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Customers\Models\Customer;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\Subscription;
use App\Modules\Services\Support\Cycle;
use App\Modules\Settings\Services\SettingsResolver;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Alineación de los servicios de un cliente a su fecha única de facturación
 * (RN-BIL-067). Lleva la fecha comercial y next_invoice_date de cada servicio
 * elegible a la primera fecha única igual o posterior a su fecha comercial
 * actual, y cobra el tramo entre ambas prorrateado por días sobre el precio de
 * su suscripción, en una sola factura de ajuste. Con billing.unified_date.
 * charge_alignment en falso el tramo se registra sin cobro (cortesía).
 *
 * preview() solo calcula; align() escribe y emite la factura. Comparten build().
 */
final class BillingAlignmentService
{
    public function __construct(
        private readonly SettingsResolver $settings,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>|null  $serviceIds
     * @return array<string, mixed>
     */
    public function preview(Customer $customer, ?array $serviceIds): array
    {
        return $this->build($customer, $serviceIds, commit: false);
    }

    /**
     * @param  list<string>|null  $serviceIds
     * @return array<string, mixed>
     */
    public function align(Customer $customer, ?array $serviceIds): array
    {
        return DB::transaction(fn (): array => $this->build($customer, $serviceIds, commit: true));
    }

    /**
     * @param  list<string>|null  $serviceIds
     * @return array<string, mixed>
     */
    private function build(Customer $customer, ?array $serviceIds, bool $commit): array
    {
        $ctx = ['customer' => $customer->id];
        $charge = (bool) $this->settings->get('billing.unified_date.charge_alignment', $ctx);
        $cycles = array_values(array_filter((array) $this->settings->get('billing.unified_date.cycles', $ctx), 'is_string'));
        $month = (int) $customer->billing_anchor_month;
        $day = (int) $customer->billing_anchor_day;

        $query = Service::query()->with('product')->where('customer_id', $customer->id)->whereNull('deleted_at');
        if ($serviceIds !== null && $serviceIds !== []) {
            $query->whereIn('id', $serviceIds);
        }
        $services = $query->orderBy('created_at')->orderBy('id')->get();

        $lines = [];
        $excluded = [];
        $items = [];
        $totalMinor = 0;
        $currency = null;

        foreach ($services as $service) {
            $label = (string) $service->label;
            $sub = Subscription::query()->where('service_id', $service->id)->where('status', 'active')->first();

            if ($service->status !== 'active' || $sub === null) {
                $excluded[] = ['service_id' => $service->id, 'service_label' => $label, 'reason' => 'service_not_active'];

                continue;
            }
            if (! in_array($sub->cycle, $cycles, true)) {
                $excluded[] = ['service_id' => $service->id, 'service_label' => $label, 'reason' => 'cycle_not_eligible'];

                continue;
            }

            $current = CarbonImmutable::parse($service->commercial_due_date ?? $sub->next_invoice_date);
            $newDue = $this->anchorOnOrAfter($current, $month, $day);
            if ($newDue->equalTo($current)) {
                $excluded[] = ['service_id' => $service->id, 'service_label' => $label, 'reason' => 'already_aligned'];

                continue;
            }

            $gapDays = (int) $current->diffInDays($newDue);
            $cycleDays = (int) $current->diffInDays(CarbonImmutable::parse(Cycle::add($current->toDateString(), (string) $sub->cycle)));
            $amountMinor = $cycleDays > 0 ? (int) round((int) $sub->price_minor * $gapDays / $cycleDays) : 0;
            $lineCurrency = trim((string) $sub->currency);
            $currency ??= $lineCurrency;

            $lines[] = [
                'service_id' => $service->id,
                'service_label' => $label,
                'cycle' => (string) $sub->cycle,
                'current_due_date' => $current->toDateString(),
                'new_due_date' => $newDue->toDateString(),
                'days' => $gapDays,
                'amount' => ['amount_minor' => $amountMinor, 'currency' => $lineCurrency],
            ];
            $totalMinor += $amountMinor;

            $taxed = ! ($customer->tax_treatment === 'export' && $service->product?->export_eligible);
            $items[] = [
                'service_id' => $service->id, 'subscription_id' => $sub->id, 'product_id' => $service->product_id,
                'description' => "Alineación a fecha única · {$label} ({$gapDays} días)",
                'period_start' => $current->toDateString(), 'period_end' => $newDue->toDateString(),
                'amount_minor' => $amountMinor, 'taxed' => $taxed, 'brand_id' => $service->brand_id,
            ];

            if ($commit) {
                $service->forceFill(['commercial_due_date' => $newDue->toDateString()])->save();
                $sub->forceFill(['next_invoice_date' => $newDue->toDateString()])->save();
            }
        }

        $invoiceId = null;
        if ($commit) {
            if ($charge && $totalMinor > 0 && $items !== []) {
                $invoice = $this->invoices->draftAlignment($customer->id, (string) $items[0]['brand_id'], (string) $currency, $items);
                $this->invoices->autoIssue($invoice);
                $invoiceId = $invoice->id;
            }
            $this->audit->record('customer.billing_aligned', 'customer', $customer->id, null, [
                'anchor_month' => $month, 'anchor_day' => $day, 'charged' => $charge,
                'invoice_id' => $invoiceId, 'aligned' => count($lines), 'excluded' => count($excluded), 'total_minor' => $totalMinor,
            ], customerId: $customer->id);
        }

        return [
            'customer_id' => $customer->id,
            'anchor_date' => $this->anchorOnOrAfter(CarbonImmutable::today(), $month, $day)->toDateString(),
            'charged' => $charge,
            'invoice_id' => $invoiceId,
            'lines' => $lines,
            'excluded' => $excluded,
            'total' => ['amount_minor' => $totalMinor, 'currency' => $currency ?? trim((string) $customer->currency)],
        ];
    }

    /** Primera fecha con ese mes y día (día 1-28, siempre válida) igual o posterior a la referencia. */
    private function anchorOnOrAfter(CarbonImmutable $ref, int $month, int $day): CarbonImmutable
    {
        $candidate = CarbonImmutable::create($ref->year, $month, $day)->startOfDay();

        return $candidate->lt($ref->startOfDay()) ? $candidate->addYear() : $candidate;
    }
}
