<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Contracts\EInvoiceConnector;
use App\Modules\Billing\Events\InvoiceDiscarded;
use App\Modules\Billing\Events\InvoiceDrafted;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\InvoiceVoided;
use App\Modules\Billing\Jobs\SubmitEInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\PaymentAllocation;
use App\Modules\Brands\Services\DocumentNumberAllocator;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Events\OrderApproved;
use App\Modules\Orders\Services\OrderTotals;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\Subscription;
use App\Modules\Services\Services\CancellationService;
use App\Modules\Services\Services\PlanChangeService;
use App\Modules\Services\Support\Cycle;
use App\Modules\Settings\Services\SettingsResolver;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Casos de uso de comprobantes (M-BIL §4, franja MVP): borrador desde el
 * pedido aprobado y desde la renovación, emisión con serie y número de BRD
 * (bloqueo de document_series, RN-BIL-016), envío al conector electrónico y
 * anulación sin pagos. Importes en céntimos, IGV de `tax_rates` (RN-BIL-023)
 * sobre la base gravada del total (RN-BIL-026), repartido entre las líneas.
 */
final class InvoiceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CurrentOrganization $organization,
        private readonly DocumentNumberAllocator $numbers,
        private readonly SettingsReader $settings,
    ) {}

    /** OrderApproved → factura inicial en `draft` (M-BIL §9). Idempotente por pedido. */
    public function draftFromOrder(OrderApproved $event): ?Invoice
    {
        return DB::transaction(function () use ($event): ?Invoice {
            $exists = Invoice::query()->whereRaw("custom->>'order_id' = ?", [$event->id])->where('status', '<>', 'void')->exists();
            if ($exists) {
                return null;
            }
            $items = DB::table('order_items')->where('order_id', $event->id)->whereIn('id', $event->itemIds)->orderBy('created_at')->orderBy('id')->get();
            $start = now()->toDateString();
            // Cliente con fecha única: la primera factura de un servicio nuevo se prorratea
            // de la activación a la siguiente fecha única (RN-BIL-068).
            $customer = Customer::query()->find($event->customerId);
            $unified = $customer !== null && $customer->invoice_consolidation === 'unified_date'
                && $customer->billing_anchor_month !== null && $customer->billing_anchor_day !== null;
            $uCycles = $unified ? array_values(array_filter((array) app(SettingsResolver::class)->get('billing.unified_date.cycles', ['customer' => $customer->id]), 'is_string')) : [];
            $uMinDays = $unified ? (int) app(SettingsResolver::class)->get('billing.unified_date.min_prorated_days', ['customer' => $customer->id]) : 0;
            $rate = null;
            $lines = [];
            foreach ($items as $item) {
                $config = json_decode((string) $item->config, true) ?: [];
                $cycle = $config['cycle'] ?? null;
                $setup = ($config['kind'] ?? null) === 'setup_fee';
                $recurring = ! $setup && Cycle::isRecurring($cycle);
                $rate ??= $config['tax']['rate_percent'] ?? null;
                $periodEnd = $recurring ? self::periodEnd($start, (string) $cycle) : null;
                $amount = OrderTotals::lineAmount((string) $item->quantity, (int) $item->unit_price_minor);
                if ($recurring && $unified && in_array($cycle, $uCycles, true)) {
                    [$due, $covered, $cycleDays] = self::unifiedFirstPeriod($start, (string) $cycle, (int) $customer->billing_anchor_month, (int) $customer->billing_anchor_day, $uMinDays);
                    $periodEnd = $due;
                    $amount = $cycleDays > 0 ? (int) round($amount * $covered / $cycleDays) : $amount;
                    if ($item->service_id !== null) {
                        // El servicio queda con su vencimiento en la fecha única; al activarse, next_invoice_date sale de aquí.
                        DB::table('services')->where('id', $item->service_id)->update(['commercial_due_date' => $due, 'updated_at' => now()]);
                    }
                }
                $lines[] = [
                    'kind' => $recurring ? 'service' : 'one_time', 'service_id' => $setup ? null : $item->service_id, 'subscription_id' => null,
                    'product_id' => $item->product_id, 'description' => $item->description,
                    'period_start' => $recurring ? $start : null, 'period_end' => $periodEnd,
                    'quantity' => (string) $item->quantity, 'unit_price_minor' => (int) $item->unit_price_minor,
                    'amount_minor' => $amount,
                    'taxed' => ($config['tax']['treatment'] ?? 'taxed') !== 'export',
                ];
            }
            if ($lines === []) {
                return null;
            }

            return $this->createDraft($event->customerId, $event->brandId, $event->currency, $lines, $rate ?? $this->taxRate()['rate_percent'], null, [
                'order_id' => $event->id, 'origin' => 'order',
            ]);
        });
    }

    /**
     * Borrador de renovación de una suscripción `active` (RN-BIL-001/002): un
     * solo comprobante no anulado por suscripción y periodo; bloquea la
     * suscripción, verifica dentro de la transacción y adelanta
     * `next_invoice_date` un ciclo.
     */
    public function draftRenewal(string $subscriptionId): ?Invoice
    {
        return DB::transaction(function () use ($subscriptionId): ?Invoice {
            $sub = Subscription::query()->lockForUpdate()->find($subscriptionId);
            if ($sub === null || $sub->status !== 'active' || ! Cycle::isRecurring($sub->cycle)) {
                return null;
            }
            $service = Service::query()->with('product')->find($sub->service_id);
            if ($service === null || $service->status !== 'active') {
                return null;
            }
            $start = $sub->next_invoice_date->toDateString();
            if (CancellationService::endsBefore((string) $service->id, $start)) {
                return null; // RN-SRV-036: el cliente canceló y no llega a ese periodo
            }
            $new = PlanChangeService::renewalTerms((string) $service->id, $start);
            $price = $new['price_minor'] ?? (int) $sub->price_minor;
            $label = $new['label'] ?? $service->label;
            $duplicate = InvoiceItem::query()->where('subscription_id', $sub->id)->where('period_start', $start)
                ->whereIn('invoice_id', Invoice::query()->where('status', '<>', 'void')->select('id'))->exists();
            if ($duplicate) {
                return null;
            }
            $customer = Customer::query()->findOrFail($service->customer_id);
            $taxed = ! ($customer->tax_treatment === 'export' && $service->product?->export_eligible);
            $tax = $this->taxRate();
            $quantity = (string) $sub->quantity;
            $lines = [[
                'kind' => 'service', 'service_id' => $service->id, 'subscription_id' => $sub->id, 'product_id' => $service->product_id,
                'description' => "Renovación · {$label}", 'period_start' => $start, 'period_end' => self::periodEnd($start, $sub->cycle),
                'quantity' => $quantity, 'unit_price_minor' => $price,
                'amount_minor' => OrderTotals::lineAmount($quantity, $price), 'taxed' => $taxed,
            ]];
            $invoice = $this->createDraft($service->customer_id, $service->brand_id, trim((string) $sub->currency), $lines, $tax['rate_percent'], $start, [
                'origin' => 'renewal', 'subscription_id' => $sub->id, 'period_start' => $start,
            ]);
            $sub->forceFill(['next_invoice_date' => Cycle::add($start, $sub->cycle)])->save();

            return $invoice;
        });
    }

    /**
     * Factura ad-hoc para el checkout de autoservicio de la web (sin pedido ni
     * servicio todavía: el aprovisionamiento lo hace el admin tras el pago).
     * Crea solo el borrador con IGV: se emite al confirmarse el pago (RN-BIL-074,
     * `custom.issue_on_payment`). `custom.self_service=true`
     * marca el comprobante para que, al pagarse, se cree el usuario del cliente.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $custom
     */
    public function draftForCheckout(string $customerId, string $brandId, string $currency, array $lines, array $custom): Invoice
    {
        return DB::transaction(fn (): Invoice => $this->createDraft($customerId, $brandId, $currency, $lines, $this->taxRate()['rate_percent'], null, $custom + ['issue_on_payment' => true]));
    }

    /**
     * Borrador de factura o boleta manual (P-BIL-04): líneas libres a mano, sin pedido ni servicio.
     * Tipo elegido por el operador; con `export` ninguna línea lleva IGV. Sigue siendo `draft`:
     * la emisión pasa por `issue()` (serie del tipo y `hub_take_document_number()`).
     *
     * @param  list<array{description: string, quantity: string, unit_price_minor: int}>  $items
     */
    public function draftManual(string $customerId, string $brandId, string $type, string $currency, string $treatment, ?string $dueDate, array $items, ?string $notes): Invoice
    {
        $taxed = $treatment === 'taxed';
        $lines = array_map(static function (array $i) use ($taxed): array {
            $amount = OrderTotals::lineAmount($i['quantity'], $i['unit_price_minor']);

            return ['kind' => 'one_time', 'service_id' => null, 'subscription_id' => null, 'product_id' => null, 'description' => $i['description'],
                'period_start' => null, 'period_end' => null, 'quantity' => $i['quantity'], 'unit_price_minor' => $i['unit_price_minor'],
                'amount_minor' => $amount, 'taxed' => $taxed];
        }, $items);

        return DB::transaction(function () use ($customerId, $brandId, $type, $currency, $dueDate, $lines, $notes): Invoice {
            $invoice = $this->createDraft($customerId, $brandId, $currency, $lines, $this->taxRate()['rate_percent'], $dueDate, ['origin' => 'manual']);
            // Tipo explícito del operador (factura o boleta), en lugar del derivado del cliente.
            $invoice->forceFill(['type' => $type, 'notes' => $notes])->save();

            return $invoice;
        });
    }

    /**
     * Factura de ajuste al alinear servicios a la fecha única (RN-BIL-067): una
     * línea `adjustment` por servicio con el tramo prorrateado ya calculado.
     *
     * @param  list<array{service_id: ?string, subscription_id: ?string, product_id: ?string, description: string, period_start: string, period_end: string, amount_minor: int, taxed: bool}>  $items
     */
    public function draftAlignment(string $customerId, string $brandId, string $currency, array $items): Invoice
    {
        $lines = array_map(static fn (array $i): array => [
            'kind' => 'adjustment', 'service_id' => $i['service_id'], 'subscription_id' => $i['subscription_id'],
            'product_id' => $i['product_id'], 'description' => $i['description'],
            'period_start' => $i['period_start'], 'period_end' => $i['period_end'],
            'quantity' => '1', 'unit_price_minor' => $i['amount_minor'], 'amount_minor' => $i['amount_minor'], 'taxed' => $i['taxed'],
        ], $items);

        return DB::transaction(fn (): Invoice => $this->createDraft($customerId, $brandId, $currency, $lines, $this->taxRate()['rate_percent'], null, ['origin' => 'alignment']));
    }

    /**
     * Renovación agrupada de un cliente con fecha única (RN-BIL-066): una sola
     * factura con una línea por suscripción `active` elegible y debida; dedup por
     * (subscription_id, period_start) y avance de cada `next_invoice_date` un
     * ciclo. Devuelve null si no hay nada que facturar.
     *
     * @param  list<string>  $subscriptionIds
     */
    public function draftUnifiedRenewal(string $customerId, array $subscriptionIds): ?Invoice
    {
        return DB::transaction(function () use ($customerId, $subscriptionIds): ?Invoice {
            $customer = Customer::query()->find($customerId);
            if ($customer === null) {
                return null;
            }
            $tax = $this->taxRate();
            $lines = [];
            $subs = [];
            $brandId = null;
            $currency = null;
            $dueDate = null;
            foreach ($subscriptionIds as $id) {
                $sub = Subscription::query()->lockForUpdate()->find($id);
                if ($sub === null || $sub->status !== 'active' || ! Cycle::isRecurring($sub->cycle)) {
                    continue;
                }
                $service = Service::query()->with('product')->find($sub->service_id);
                if ($service === null || $service->status !== 'active' || $service->customer_id !== $customerId) {
                    continue;
                }
                $start = $sub->next_invoice_date->toDateString();
                if (CancellationService::endsBefore((string) $service->id, $start)) {
                    continue;
                }
                $new = PlanChangeService::renewalTerms((string) $service->id, $start);
                $price = $new['price_minor'] ?? (int) $sub->price_minor;
                $label = $new['label'] ?? $service->label;
                $duplicate = InvoiceItem::query()->where('subscription_id', $sub->id)->where('period_start', $start)
                    ->whereIn('invoice_id', Invoice::query()->where('status', '<>', 'void')->select('id'))->exists();
                if ($duplicate) {
                    continue;
                }
                $taxed = ! ($customer->tax_treatment === 'export' && $service->product?->export_eligible);
                $quantity = (string) $sub->quantity;
                $lines[] = [
                    'kind' => 'service', 'service_id' => $service->id, 'subscription_id' => $sub->id, 'product_id' => $service->product_id,
                    'description' => "Renovación · {$label}", 'period_start' => $start, 'period_end' => self::periodEnd($start, $sub->cycle),
                    'quantity' => $quantity, 'unit_price_minor' => $price,
                    'amount_minor' => OrderTotals::lineAmount($quantity, $price), 'taxed' => $taxed,
                ];
                $subs[] = $sub;
                $brandId ??= $service->brand_id;
                $currency ??= trim((string) $sub->currency);
                $dueDate = $dueDate === null ? $start : min($dueDate, $start);
            }
            if ($lines === []) {
                return null;
            }
            $invoice = $this->createDraft($customerId, (string) $brandId, (string) $currency, $lines, $tax['rate_percent'], $dueDate, ['origin' => 'renewal_unified']);
            foreach ($subs as $sub) {
                $sub->forceFill(['next_invoice_date' => Cycle::add($sub->next_invoice_date->toDateString(), $sub->cycle)])->save();
            }

            return $invoice;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $custom
     */
    private function createDraft(string $customerId, string $brandId, string $currency, array $lines, string $rate, ?string $dueDate, array $custom): Invoice
    {
        $customer = Customer::query()->findOrFail($customerId);
        $entity = DB::table('brands')->where('id', $brandId)->value('default_legal_entity_id');
        $totals = OrderTotals::compute($lines, $rate);
        $taxes = self::distributeTax($lines, $rate, $totals['tax_minor']);
        $taxRateId = $this->taxRate()['id'];
        $allExport = collect($lines)->every(fn (array $l) => ! $l['taxed']);

        $invoice = new Invoice;
        $invoice->forceFill([
            'legal_entity_id' => $entity, 'brand_id' => $brandId, 'customer_id' => $customer->id, 'type' => self::typeFor($customer),
            'status' => 'draft', 'fiscal_status' => 'not_applicable', 'tax_treatment' => $allExport ? 'export' : 'taxed', 'currency' => $currency,
            'due_date' => $dueDate, 'subtotal_minor' => $totals['subtotal_minor'], 'discount_minor' => 0, 'tax_minor' => $totals['tax_minor'],
            'total_minor' => $totals['total_minor'], 'balance_minor' => 0, 'custom' => $custom + ['tax_rate_percent' => $rate],
            'locale' => $customer->locale ?? 'es',
        ])->save();
        foreach ($lines as $i => $line) {
            $item = new InvoiceItem;
            $item->forceFill([
                'invoice_id' => $invoice->id, 'kind' => $line['kind'], 'service_id' => $line['service_id'], 'subscription_id' => $line['subscription_id'],
                'product_id' => $line['product_id'], 'description' => $line['description'], 'period_start' => $line['period_start'], 'period_end' => $line['period_end'],
                'quantity' => $line['quantity'], 'unit_price_minor' => $line['unit_price_minor'], 'discount_minor' => 0, 'subtotal_minor' => $line['amount_minor'],
                'tax_rate_id' => $line['taxed'] ? $taxRateId : null, 'tax_minor' => $taxes[$i], 'total_minor' => $line['amount_minor'] + $taxes[$i],
                'currency' => $currency, 'sort_order' => $i,
            ])->save();
        }
        $this->audit->record('invoice.drafted', 'invoice', $invoice->id, null, $invoice->refresh()->attributesToArray(), $custom, $customer->id);
        InvoiceDrafted::dispatch($invoice->organization_id, $invoice->id, $customer->id);

        return $invoice;
    }

    /**
     * Con `hub.billing.auto_issue` emite el borrador recién creado fuera de su
     * transacción: si falla (sin serie, p. ej.) el borrador queda y se reporta.
     */
    public function autoIssue(?Invoice $invoice): void
    {
        if ($invoice === null || ! config('hub.billing.auto_issue', false)) {
            return;
        }
        try {
            $this->issue($invoice, null);
        } catch (ProblemException $e) {
            report($e);
        }
    }

    /**
     * `draft → issued` (docs/03 §3): serie activa de la entidad emisora para el
     * tipo, número tomado con bloqueo en esta misma transacción (si algo falla
     * después, el número vuelve a quedar libre: sin huecos), saldo = total y
     * `fiscal_status = pending` con el envío electrónico en cola `billing`.
     */
    public function issue(Invoice $invoice, ?int $version): Invoice
    {
        return DB::transaction(function () use ($invoice, $version): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($version !== null) {
                VersionGuard::check($invoice, $version);
            }
            if ($invoice->status !== 'draft') {
                throw new ProblemException(409, 'invalid_transition', "Solo se emite un comprobante en borrador (estado actual: {$invoice->status}).", ['status' => $invoice->status]);
            }
            if (! $invoice->items()->exists()) {
                throw new ProblemException(409, 'invalid_transition', 'El comprobante no tiene líneas.');
            }
            $series = $this->activeSeries($invoice);
            $before = $invoice->attributesToArray();
            $number = $this->numbers->take((string) $series->id);
            $today = now()->toDateString();
            // Sin vencimiento propio (factura inicial): emisión + billing.initial_invoice_due_days (CFG; 0 = vence el mismo día).
            $dueDays = max(0, $this->settings->int('billing.initial_invoice_due_days', 7));
            $invoice->forceFill([
                'document_series_id' => $series->id, 'series' => $series->series, 'number' => $number, 'issue_date' => $today,
                'due_date' => $invoice->due_date?->toDateString() ?? now()->addDays($dueDays)->toDateString(), 'issued_at' => now(), 'issued_by' => Auth::id(),
                'status' => 'issued', 'fiscal_status' => 'pending', 'balance_minor' => $invoice->total_minor,
            ])->save();
            $this->audit->record('invoice.issued', 'invoice', $invoice->id, $before, $invoice->refresh()->attributesToArray(), ['number' => $invoice->fullNumber()], $invoice->customer_id);
            InvoiceIssued::dispatch($invoice->organization_id, $invoice->id, $invoice->customer_id);
            SubmitEInvoice::dispatch($invoice->id)->onQueue('billing')->afterCommit();

            return $invoice;
        });
    }

    /** Serie con la que se numerará; sin ella no se puede emitir (ni conviene cobrar). */
    public function activeSeries(Invoice $invoice): object
    {
        return DB::table('document_series')->where('organization_id', $invoice->organization_id)->where('legal_entity_id', $invoice->legal_entity_id)
            ->where('document_type', $invoice->type)->where('is_active', true)->orderBy('series')->first(['id', 'series'])
            ?? throw new ProblemException(409, 'series_missing', "La entidad emisora no tiene una serie activa para {$this->typeLabel($invoice->type)}.", ['type' => $invoice->type]);
    }

    /**
     * Anulación (docs/03 §3): emitido sin pagos aplicados → `void`. Si SUNAT ya lo aceptó, se pide
     * la baja al proveedor y el comprobante solo pasa a `void` cuando SUNAT la acepta; mientras tanto
     * queda `einvoice.void_pending` y CheckPendingEInvoices consulta la respuesta (RN-BIL-072).
     */
    public function void(Invoice $invoice, string $reason, ?int $version, EInvoiceConnector $connector): Invoice
    {
        $invoice = DB::transaction(function () use ($invoice, $reason, $version): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($version !== null) {
                VersionGuard::check($invoice, $version);
            }
            if ($invoice->status === 'draft') {
                // docs/03 §3 admite draft → void, pero el CHECK de schema.sql exige serie y número fuera de `draft` (D-xx pendiente).
                throw new ProblemException(409, 'invalid_transition', 'Un borrador no se anula: no tiene número. Elimínelo (pendiente en la franja MVP) o emítalo.', ['status' => 'draft']);
            }
            if ($invoice->status !== 'issued') {
                throw new ProblemException(409, 'invalid_transition', "No se puede anular un comprobante en estado {$invoice->status}.", ['status' => $invoice->status]);
            }
            if ($invoice->balance_minor !== $invoice->total_minor) {
                throw new ProblemException(409, 'invoice_has_payments', 'El comprobante tiene pagos aplicados: corríjalo con una nota de crédito.');
            }
            if ($invoice->fiscal_status === 'pending') {
                throw new ProblemException(409, 'einvoice_pending', 'El comprobante aún espera la respuesta de SUNAT; anúlelo cuando esté aceptado o rechazado.');
            }
            if ($this->hasReportedPayments($invoice)) {
                throw new ProblemException(409, 'invoice_has_pending_payments', 'Hay vouchers por validar aplicados a este comprobante: valídelos contra otro comprobante o rechácelos antes de anular.');
            }
            if ($invoice->fiscal_status !== 'accepted') {
                return $this->markVoid($invoice, $reason, $invoice->fiscal_status);
            }
            if (isset($invoice->custom['einvoice']['void_pending'])) {
                throw new ProblemException(409, 'einvoice_void_pending', 'La baja ya se pidió y espera la respuesta de SUNAT.');
            }
            $days = $this->settings->get('billing.einvoice.void_deadline_days');
            if (is_numeric($days) && $invoice->issue_date !== null && now()->toDateString() > $invoice->issue_date->copy()->addDays((int) $days)->toDateString()) {
                throw new ProblemException(409, 'einvoice_void_deadline_passed', 'Pasó el plazo para dar de baja este comprobante: corríjalo con una nota de crédito.');
            }
            $custom = $invoice->custom ?? [];
            $custom['einvoice']['void_pending'] = ['reason' => $reason, 'requested_at' => now()->toIso8601String(), 'reference' => null];
            $invoice->forceFill(['custom' => $custom])->save();

            return $invoice;
        });
        if ($invoice->status === 'void') {
            return $invoice;
        }

        // Fuera del bloqueo: el proveedor puede tardar.
        $document = $this->document($invoice) + ['einvoice_provider' => $invoice->custom['einvoice']['provider'] ?? null];
        $result = $connector->void((string) ($invoice->custom['einvoice']['reference'] ?? $invoice->fullNumber()), $reason, "invoice:{$invoice->id}:void", $document);
        $settled = $this->settleVoid($invoice->id, $reason, $result);
        if ($result['status'] === 'rejected' || ($result['status'] === 'error' && $result['code'] !== null)) {
            throw new ProblemException(502, 'einvoice_error', 'El proveedor de facturación electrónica no aceptó la baja: '.$result['message']);
        }

        return $settled;
    }

    /**
     * Aplica la respuesta a una baja pedida. `pending` y un error sin respuesta la dejan en espera.
     *
     * @param  array<string, mixed>  $result
     */
    public function settleVoid(string $invoiceId, string $reason, array $result): Invoice
    {
        return DB::transaction(function () use ($invoiceId, $reason, $result): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoiceId);
            $custom = $invoice->custom ?? [];
            if (! isset($custom['einvoice']['void_pending'])) {
                return $invoice;
            }
            $this->submission($invoice, 'void', $result);
            if ($result['status'] === 'pending' || ($result['status'] === 'error' && $result['code'] === null)) {
                $custom['einvoice']['void_pending']['reference'] = $result['reference'] ?? $custom['einvoice']['void_pending']['reference'] ?? null;
                $invoice->forceFill(['custom' => $custom])->save();

                return $invoice;
            }
            unset($custom['einvoice']['void_pending']);
            $custom['einvoice']['void_message'] = $result['message'];
            $invoice->forceFill(['custom' => $custom])->save();
            if ($result['status'] !== 'accepted') {
                $this->audit->record('invoice.void_rejected', 'invoice', $invoice->id, null, null, ['code' => $result['code'], 'message' => $result['message']], $invoice->customer_id);

                return $invoice;
            }

            return $this->markVoid($invoice, $reason, 'voided');
        });
    }

    private function markVoid(Invoice $invoice, string $reason, string $fiscal): Invoice
    {
        $before = $invoice->attributesToArray();
        $invoice->forceFill(['status' => 'void', 'fiscal_status' => $fiscal, 'voided_at' => now(), 'void_reason' => $reason, 'balance_minor' => 0])->save();
        $this->audit->record('invoice.voided', 'invoice', $invoice->id, $before, $invoice->refresh()->attributesToArray(), ['reason' => $reason], $invoice->customer_id);
        $this->rewindRenewal($invoice);
        InvoiceVoided::dispatch($invoice->organization_id, $invoice->id, $invoice->customer_id);

        return $invoice;
    }

    /**
     * Al anular una renovación, la suscripción vuelve a `next_invoice_date` =
     * inicio del periodo anulado: el job vuelve a facturar ese periodo (la
     * comprobación de duplicados ya ignora las anuladas). Si no, el periodo
     * quedaría sin facturar para siempre.
     */
    private function rewindRenewal(Invoice $invoice): void
    {
        $custom = $invoice->custom ?? [];
        if (($custom['origin'] ?? null) !== 'renewal' || empty($custom['subscription_id']) || empty($custom['period_start'])) {
            return;
        }
        $sub = Subscription::query()->lockForUpdate()->find($custom['subscription_id']);
        if ($sub !== null && $sub->next_invoice_date->toDateString() > (string) $custom['period_start']) {
            $sub->forceFill(['next_invoice_date' => (string) $custom['period_start']])->save();
        }
    }

    /** Pagos `reported` (vouchers por validar) con aplicación a este comprobante. */
    private function hasReportedPayments(Invoice $invoice): bool
    {
        return PaymentAllocation::query()->where('invoice_id', $invoice->id)->whereHas('payment', fn ($q) => $q->where('status', 'reported'))->exists();
    }

    /**
     * Pedido anulado (docs/03 §7, draft/approved → cancelled: "factura borrador
     * a void"): el borrador se descarta (el esquema no admite `void` sin número)
     * y el comprobante emitido sin pagos se anula. Con pagos (o SUNAT pendiente)
     * se deja, se audita `invoice.cancel_skipped` y finanzas lo resuelve con nota de crédito.
     */
    public function cancelForOrder(string $orderId, string $reason, EInvoiceConnector $connector): void
    {
        $invoices = Invoice::query()->whereRaw("custom->>'order_id' = ?", [$orderId])->where('status', '<>', 'void')->get();
        foreach ($invoices as $invoice) {
            $this->cancelDependent($invoice, $reason, $connector);
        }
    }

    /** Servicio cancelado: sus renovaciones abiertas sin pagos se anulan (o se descartan si son borrador). */
    public function cancelForService(string $serviceId, string $reason, EInvoiceConnector $connector): void
    {
        $subscriptions = Subscription::query()->where('service_id', $serviceId)->pluck('id')->all();
        if ($subscriptions === []) {
            return;
        }
        $invoices = Invoice::query()->whereRaw("custom->>'origin' = 'renewal'")->whereIn(DB::raw("custom->>'subscription_id'"), $subscriptions)
            ->whereIn('status', ['draft', ...PaymentService::OPEN_STATUSES])->get();
        foreach ($invoices as $invoice) {
            $this->cancelDependent($invoice, $reason, $connector);
        }
    }

    private function cancelDependent(Invoice $invoice, string $reason, EInvoiceConnector $connector): void
    {
        try {
            if ($invoice->status === 'draft') {
                $this->discardDraft($invoice, $reason);
            } elseif ($invoice->status === 'issued' && $invoice->balance_minor === $invoice->total_minor) {
                $this->void($invoice, $reason, null, $connector);
            } else {
                throw new ProblemException(409, 'invoice_has_payments', "El comprobante {$invoice->fullNumber()} tiene pagos: requiere nota de crédito.");
            }
        } catch (ProblemException $e) {
            // Queda abierto para que finanzas lo resuelva; se deja constancia.
            $this->audit->record('invoice.cancel_skipped', 'invoice', $invoice->id, null, null, ['reason' => $reason, 'code' => $e->problemCode, 'detail' => $e->getMessage()], $invoice->customer_id);
            report($e);
        }
    }

    /** Borrador sin número: se elimina con sus líneas (auditado como `invoice.discarded`). */
    public function discardDraft(Invoice $invoice, string $reason): void
    {
        DB::transaction(function () use ($invoice, $reason): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->status !== 'draft') {
                throw new ProblemException(409, 'invalid_transition', 'Solo se descarta un comprobante en borrador.', ['status' => $invoice->status]);
            }
            $before = $invoice->attributesToArray();
            $invoice->items()->delete();
            $invoice->delete();
            $this->audit->record('invoice.discarded', 'invoice', $invoice->id, $before, null, ['reason' => $reason], $invoice->customer_id);
            $this->rewindRenewal($invoice);
            InvoiceDiscarded::dispatch((string) $invoice->organization_id, (string) $invoice->id, (string) $invoice->customer_id, (array) $invoice->custom);
        });
    }

    /**
     * Datos del comprobante para el conector y la representación impresa.
     *
     * @return array<string, mixed>
     */
    public function document(Invoice $invoice): array
    {
        $invoice->loadMissing(['items', 'customer', 'brand', 'legalEntity']);
        $entity = $invoice->legalEntity;
        $customer = $invoice->customer;
        $taxable = $invoice->items->where('tax_minor', '>', 0)->sum('subtotal_minor');

        $reference = null;
        if ($invoice->references_invoice_id !== null) {
            $ref = Invoice::query()->find($invoice->references_invoice_id);
            $reference = ['type' => $ref?->type, 'full_number' => $ref?->fullNumber(), 'issue_date' => $ref?->issue_date?->toDateString(),
                'reason_code' => $invoice->custom['note_reason_code'] ?? null, 'reason' => $invoice->note_reason];
        }

        return [
            'reference' => $reference,
            'id' => $invoice->id, 'type' => $invoice->type, 'type_label' => $this->typeLabel($invoice->type),
            'series' => $invoice->series, 'number' => $invoice->number, 'full_number' => $invoice->fullNumber(),
            'issue_date' => $invoice->issue_date?->toDateString(), 'due_date' => $invoice->due_date?->toDateString(),
            'currency' => trim((string) $invoice->currency), 'tax_treatment' => $invoice->tax_treatment,
            'issuer' => ['legal_name' => $entity?->legal_name, 'tax_id_type' => $entity?->tax_id_type, 'tax_id' => $entity?->tax_id, 'address' => $entity?->fiscal_address, 'brand' => $invoice->brand?->name],
            'customer' => ['legal_name' => $customer?->legal_name, 'tax_id_type' => $customer?->tax_id_type, 'tax_id' => $customer?->tax_id, 'address' => $customer?->address, 'code' => $customer?->code],
            'items' => $invoice->items->map(fn (InvoiceItem $i) => [
                'description' => $i->description, 'quantity' => (string) $i->quantity, 'unit_price_minor' => $i->unit_price_minor,
                'subtotal_minor' => $i->subtotal_minor, 'tax_minor' => $i->tax_minor, 'total_minor' => $i->total_minor,
                'period_start' => $i->period_start?->toDateString(), 'period_end' => $i->period_end?->toDateString(),
            ])->all(),
            'taxable_minor' => (int) $taxable, 'unaffected_minor' => $invoice->subtotal_minor - (int) $taxable,
            'subtotal_minor' => $invoice->subtotal_minor, 'tax_minor' => $invoice->tax_minor, 'total_minor' => $invoice->total_minor,
            'tax_rate_percent' => $invoice->custom['tax_rate_percent'] ?? null,
        ];
    }

    public function typeLabel(string $type): string
    {
        return ['invoice' => 'Factura electrónica', 'receipt' => 'Boleta de venta electrónica', 'credit_note' => 'Nota de crédito electrónica', 'debit_note' => 'Nota de débito electrónica'][$type] ?? $type;
    }

    /**
     * Factura para clientes con RUC y del extranjero (docs/08 §21: "facturas a
     * clientes del extranjero sin RUC"); boleta para DNI, CE, pasaporte o sin
     * documento en Perú. Criterio SUNAT habitual, sin regla RN en la doc (D-xx).
     */
    public static function typeFor(Customer $customer): string
    {
        return $customer->tax_id_type === 'ruc' || ($customer->country !== null && $customer->country !== 'PE') ? 'invoice' : 'receipt';
    }

    /**
     * IGV por línea con el total del comprobante calculado sobre la base
     * gravada (RN-BIL-026); la diferencia de redondeo va a la línea gravada
     * de mayor importe, así la suma de líneas cuadra con el total.
     *
     * @param  list<array{amount_minor: int, taxed: bool}>  $lines
     * @return list<int>
     */
    public static function distributeTax(array $lines, string $rate, int $totalTax): array
    {
        $taxes = array_map(fn (array $l) => $l['taxed'] ? OrderTotals::tax($l['amount_minor'], $rate) : 0, $lines);
        $diff = $totalTax - array_sum($taxes);
        if ($diff !== 0) {
            $max = null;
            foreach ($lines as $i => $l) {
                if ($l['taxed'] && ($max === null || $l['amount_minor'] > $lines[$max]['amount_minor'])) {
                    $max = $i;
                }
            }
            if ($max !== null) {
                $taxes[$max] = max(0, $taxes[$max] + $diff);
            }
        }

        return $taxes;
    }

    private static function periodEnd(string $start, string $cycle): string
    {
        return CarbonImmutable::parse(Cycle::add($start, $cycle))->subDay()->toDateString();
    }

    /**
     * Primer periodo de un servicio nuevo de un cliente con fecha única (RN-BIL-068):
     * de la activación a la siguiente fecha única. Si faltan menos de minDays, cubre
     * además el ciclo completo siguiente.
     *
     * @return array{0: string, 1: int, 2: int}  [fecha de vencimiento, días cubiertos, días del ciclo]
     */
    private static function unifiedFirstPeriod(string $start, string $cycle, int $month, int $day, int $minDays): array
    {
        $startDate = CarbonImmutable::parse($start)->startOfDay();
        $anchor = CarbonImmutable::create($startDate->year, $month, $day)->startOfDay();
        if ($anchor->lt($startDate)) {
            $anchor = $anchor->addYear();
        }
        $gap = (int) $startDate->diffInDays($anchor);
        $cycleDays = (int) $startDate->diffInDays(CarbonImmutable::parse(Cycle::add($start, $cycle)));
        if ($gap >= $minDays) {
            return [$anchor->toDateString(), $gap, $cycleDays];
        }

        return [Cycle::add($anchor->toDateString(), $cycle), $gap + $cycleDays, $cycleDays];
    }

    /** @param array<string, mixed> $result */
    private function submission(Invoice $invoice, string $operation, array $result): void
    {
        $attempt = (int) DB::table('einvoice_submissions')->where('invoice_id', $invoice->id)->where('operation', $operation)->max('attempt') + 1;
        DB::table('einvoice_submissions')->insert([
            'id' => (string) Str::uuid7(), 'organization_id' => $invoice->organization_id, 'invoice_id' => $invoice->id,
            'provider' => $result['provider'], 'operation' => $operation, 'attempt' => $attempt,
            'status' => ['pending' => 'sent', 'not_found' => 'error'][$result['status']] ?? $result['status'], 'provider_reference' => $result['reference'], 'response_code' => $result['code'],
            'response_message' => $result['message'], 'sent_at' => now(), 'responded_at' => now(), 'created_by' => Auth::id(),
        ]);
    }

    /** @return array{id: string, rate_percent: string} tasa de IGV vigente (RN-BIL-023: nunca fija en el código) */
    public function taxRate(): array
    {
        $today = now()->toDateString();
        $row = DB::table('tax_rates')->where('organization_id', $this->organization->id())->where('code', 'igv')
            ->where('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $today))
            ->orderByDesc('effective_from')->first(['id', 'rate_percent']);
        if ($row === null) {
            throw new ProblemException(409, 'tax_rate_missing', 'No hay tasa de IGV vigente en tax_rates.');
        }

        return ['id' => (string) $row->id, 'rate_percent' => (string) $row->rate_percent];
    }
}
