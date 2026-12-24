<?php

declare(strict_types=1);

namespace App\Modules\Services\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Orders\Services\OrderTotals;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\Subscription;
use App\Modules\Services\Support\Cycle;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Renovación por adelantado (RN-SRV-035): un periodo más desde el vencimiento actual, al precio de la
 * suscripción. Se cobra como borrador que se emite al pagar; si nadie paga, la renovación normal sigue
 * su curso. Al pagarse, AdvanceCommercialDueDate corre el vencimiento y la próxima factura.
 */
final class EarlyRenewalService
{
    private const ORIGIN = 'early_renewal';

    public function __construct(
        private readonly ServiceRequestStore $requests,
        private readonly InvoiceService $invoices,
        private readonly CardPaymentService $cards,
        private readonly SettingsReader $settings,
    ) {}

    /** @return array<string, mixed> */
    public function options(Service $service): array
    {
        try {
            $sub = $this->assertRenewable($service);
        } catch (ProblemException $e) {
            return ['available' => false, 'reason' => $e->getMessage(), 'invoice_id' => $e->extra['invoice_id'] ?? null];
        }
        $t = $this->terms($service, $sub);

        return ['available' => true, 'reason' => null, 'invoice_id' => null, 'period_start' => $t['start'], 'period_end' => $t['end'], 'currency' => trim((string) $sub->currency),
            'subtotal_minor' => $t['amount'], 'tax_minor' => $t['tax'], 'total_minor' => $t['amount'] + $t['tax']];
    }

    /** @return string enlace de pago */
    public function pay(Service $service, int $expectedTotalMinor, string $idempotencyKey, ?string $payerEmail): string
    {
        if (! $this->cards->enabled()) {
            throw new ProblemException(409, 'card_payment_unavailable', 'El pago en línea no está disponible. Escríbanos para renovar.');
        }
        $invoice = DB::transaction(function () use ($service, $expectedTotalMinor): Invoice {
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            $sub = $this->assertRenewable($service);
            $t = $this->terms($service, $sub);
            if ($t['amount'] + $t['tax'] !== $expectedTotalMinor) {
                throw new ProblemException(409, 'quote_changed', 'El importe cambió. Revíselo y confirme otra vez.', ['total_minor' => $t['amount'] + $t['tax']]);
            }
            $draft = Invoice::query()->where('customer_id', $service->customer_id)->where('status', 'draft')->where('total_minor', $expectedTotalMinor)
                ->whereRaw("custom->>'origin' = ? and custom->>'subscription_id' = ? and custom->>'period_start' = ?", [self::ORIGIN, (string) $sub->id, $t['start']])->first();

            return $draft ?? $this->invoices->draftForCheckout((string) $service->customer_id, (string) $service->brand_id, trim((string) $sub->currency), [[
                'kind' => 'service', 'service_id' => $service->id, 'subscription_id' => $sub->id, 'product_id' => $service->product_id, 'description' => 'Renovación · '.$t['label'],
                'period_start' => $t['start'], 'period_end' => $t['end'], 'quantity' => (string) $sub->quantity, 'unit_price_minor' => $t['price'], 'amount_minor' => $t['amount'], 'taxed' => $t['taxed'],
            ]], ['origin' => self::ORIGIN, 'subscription_id' => (string) $sub->id, 'period_start' => $t['start']]);
        });

        return $this->cards->start($invoice, (string) $service->customer_id, $idempotencyKey, $payerEmail)['redirect_url'];
    }

    private function assertRenewable(Service $service): Subscription
    {
        $problem = static fn (string $code, string $message, array $extra = []): ProblemException => new ProblemException(409, $code, $message, $extra);
        if (! $this->settings->bool('portal.actions.renewal.enabled', true)) {
            throw $problem('action_disabled', 'La renovación en línea no está disponible. Escríbanos.');
        }
        if (($invoice = $this->requests->unpaidInvoice((string) $service->id)) !== null) {
            throw $invoice->status === 'draft' ? $problem('renewal_in_preparation', 'Estamos preparando la factura de renovación. La verá pronto en Facturas y pagos.')
                : $problem('invoice_unpaid', 'Este servicio ya tiene una factura por pagar.', ['invoice_id' => (string) $invoice->id]);
        }
        $sub = Subscription::query()->where('service_id', $service->id)->where('status', 'active')->first();
        if ($service->status !== 'active' || $sub === null || ! Cycle::isRecurring($sub->cycle)) {
            throw $problem('service_not_eligible', 'Solo se renueva un servicio activo con pago periódico.');
        }
        $open = $this->requests->open((string) $service->id);
        if ($open !== null && ($open->type === 'cancellation' || $open->status !== 'scheduled')) {
            throw $problem('request_open', $open->type === 'cancellation' ? 'Pidió cancelar este servicio. Anule esa solicitud para renovarlo.' : 'Hay un cambio de plan en curso. Termínelo antes de renovar.');
        }
        $months = max(1, $this->settings->int('portal.actions.renewal.max_months_ahead', 12));
        if ($sub->next_invoice_date->gt(today()->addMonthsNoOverflow($months))) {
            throw $problem('renewed_far_ahead', 'Este servicio ya está pagado hasta el '.$sub->next_invoice_date->format('d/m/Y').'.');
        }

        return $sub;
    }

    /** @return array{start: string, end: string, price: int, amount: int, tax: int, taxed: bool, label: string} */
    private function terms(Service $service, Subscription $sub): array
    {
        $start = $sub->next_invoice_date->toDateString();
        $new = PlanChangeService::renewalTerms((string) $service->id, $start);
        $price = $new['price_minor'] ?? (int) $sub->price_minor;
        $amount = OrderTotals::lineAmount((string) $sub->quantity, $price);
        $taxed = ! (DB::table('customers')->where('id', $service->customer_id)->value('tax_treatment') === 'export' && $service->product?->export_eligible);

        return ['start' => $start, 'end' => CarbonImmutable::parse(Cycle::add($start, $sub->cycle))->subDay()->toDateString(), 'price' => $price, 'amount' => $amount,
            'tax' => $taxed ? OrderTotals::tax($amount, $this->invoices->taxRate()['rate_percent']) : 0, 'taxed' => $taxed, 'label' => $new['label'] ?? (string) $service->label];
    }
}
