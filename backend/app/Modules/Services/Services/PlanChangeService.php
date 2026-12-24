<?php

declare(strict_types=1);

namespace App\Modules\Services\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\OnlineDraftService;
use App\Modules\Catalog\Models\HostingPackageSpec;
use App\Modules\Catalog\Models\Plan;
use App\Modules\Catalog\Services\PriceResolver;
use App\Modules\Inventory\Models\HostingAccount;
use App\Modules\Orders\Services\OrderTotals;
use App\Modules\Services\Contracts\OrgConnectorGateways;
use App\Modules\Services\Jobs\ApplyPlanChange;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Services\Models\Subscription;
use App\Modules\Services\Support\Cycle;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cambio de plan pedido por el cliente (RN-SRV-030 a RN-SRV-034).
 *
 * Subir se cobra por los días que quedan y se aplica al confirmarse el pago; bajar se programa para
 * el vencimiento, sin devolución. El plan solo cambia en el sistema cuando cambió en el proveedor.
 */
final class PlanChangeService
{
    public function __construct(
        private readonly ServiceRequestStore $requests,
        private readonly PriceResolver $prices,
        private readonly InvoiceService $invoices,
        private readonly CardPaymentService $cards,
        private readonly OnlineDraftService $drafts,
        private readonly OrgConnectorGateways $gateways,
        private readonly SettingsReader $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Qué puede elegir el cliente y cuánto le costaría hoy.
     *
     * @return array{available: bool, reason: ?string, invoice_id: ?string, plans: list<array<string, mixed>>}
     */
    public function options(Service $service): array
    {
        try {
            $sub = $this->assertChangeable($service);
        } catch (ProblemException $e) {
            return ['available' => false, 'reason' => $e->getMessage(), 'invoice_id' => $e->extra['invoice_id'] ?? null, 'plans' => []];
        }
        $plans = [];
        foreach ($this->targets($service, $sub) as $plan) {
            $quote = $this->quote($service, $sub, $plan);
            if ($quote !== null) {
                $plans[] = $quote;
            }
        }
        usort($plans, static fn (array $a, array $b): int => $a['new_price_minor'] <=> $b['new_price_minor']);

        return ['available' => $plans !== [], 'reason' => $plans === [] ? 'No hay otro plan disponible para este servicio. Escríbanos si necesita uno a medida.' : null, 'invoice_id' => null, 'plans' => $plans];
    }

    /**
     * @param  int  $expectedTotalMinor  total que vio el cliente: si cambió, no se cobra otro importe sin avisar
     * @return array{request: ServiceRequest, redirect_url: ?string}
     */
    public function request(Service $service, string $planId, int $expectedTotalMinor, string $idempotencyKey, ?string $payerEmail): array
    {
        $open = $this->requests->open((string) $service->id);
        if ($open?->type === 'plan_change' && $open->status === 'pending_payment') {
            // Volver a intentar el mismo cambio reusa el cobro; elegir otro plan lo reemplaza.
            if ($open->to_plan_id === $planId && $open->invoice_id !== null && $open->created_at->gt(now()->subHours($this->quoteHours()))) {
                return ['request' => $open, 'redirect_url' => $this->pay($open, $idempotencyKey, $payerEmail)];
            }
            $this->cancel($open);
        }
        $request = DB::transaction(function () use ($service, $planId, $expectedTotalMinor): ServiceRequest {
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            $sub = $this->assertChangeable($service);
            $plan = $this->targets($service, $sub)->firstWhere('id', $planId);
            $quote = $plan === null ? null : $this->quote($service, $sub, $plan);
            if ($quote === null) {
                throw ProblemException::validation(['plan_id' => ['Ese plan no está disponible para este servicio.']]);
            }
            if ($quote['blocked_reason'] !== null) {
                throw ProblemException::validation(['plan_id' => [$quote['blocked_reason']]]);
            }
            if ($quote['total_minor'] !== $expectedTotalMinor) {
                throw new ProblemException(409, 'quote_changed', 'El importe cambió. Revíselo y confirme otra vez.', ['total_minor' => $quote['total_minor']]);
            }
            $upgrade = $quote['direction'] === 'upgrade';
            if ($upgrade && ! $this->cards->enabled()) {
                throw new ProblemException(409, 'card_payment_unavailable', 'El pago en línea no está disponible. Escríbanos para cambiar su plan.');
            }
            $request = $this->requests->create($service, [
                'type' => 'plan_change', 'status' => $upgrade ? 'pending_payment' : 'scheduled', 'from_plan_id' => $service->plan_id, 'to_plan_id' => $plan->id,
                'direction' => $quote['direction'], 'currency' => $quote['currency'], 'credit_minor' => $quote['credit_minor'], 'charge_minor' => $quote['charge_minor'],
                'difference_minor' => $quote['difference_minor'], 'new_price_minor' => $quote['new_price_minor'], 'effective_on' => $quote['effective_on'],
            ]);
            if ($upgrade) {
                $invoice = $this->invoices->draftForCheckout((string) $service->customer_id, (string) $service->brand_id, $quote['currency'], [[
                    'kind' => 'adjustment', 'service_id' => $service->id, 'subscription_id' => null, 'product_id' => $plan->product_id,
                    'description' => 'Cambio de plan a '.$quote['name'].' · '.$service->label, 'period_start' => now()->toDateString(),
                    'period_end' => $service->commercial_due_date->copy()->subDay()->toDateString(), 'quantity' => '1',
                    'unit_price_minor' => $quote['difference_minor'], 'amount_minor' => $quote['difference_minor'], 'taxed' => $this->taxed($service),
                ]], ['origin' => 'plan_change', 'service_request_id' => (string) $request->id]);
                $request->forceFill(['invoice_id' => $invoice->id])->save();
            }

            return $request;
        });

        return ['request' => $request, 'redirect_url' => $request->status === 'pending_payment' ? $this->pay($request, $idempotencyKey, $payerEmail) : null];
    }

    /** El cliente se arrepiente antes de pagar o antes de la fecha programada. */
    public function cancel(ServiceRequest $request): ServiceRequest
    {
        if ($request->status === 'scheduled') {
            $billed = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')->where('invoice_items.service_id', $request->service_id)
                ->where('invoice_items.kind', 'service')->where('invoice_items.period_start', '>=', $request->effective_on->toDateString())->where('invoices.status', '<>', 'void')->exists();
            if ($billed) {
                throw new ProblemException(409, 'renewal_already_billed', 'La renovación ya se facturó con el plan nuevo. Escríbanos y lo revisamos.');
            }
        } elseif ($request->status !== 'pending_payment') {
            throw new ProblemException(409, 'invalid_transition', 'Este cambio ya no se puede anular.', ['status' => $request->status]);
        }
        if ($request->invoice_id !== null && ! $this->drafts->abandon((string) $request->invoice_id)) {
            throw new ProblemException(409, 'payment_in_progress', 'Hay un pago de este cambio en proceso. Espere a que se confirme.');
        }
        $request->refresh();

        return $request->status === 'cancelled' ? $request : $this->requests->move($request, 'cancelled');
    }

    /** Se pagó la diferencia: a aplicarlo (una sola vez, aunque el aviso de pago se repita). */
    public function paid(string $invoiceId): void
    {
        $request = ServiceRequest::query()->where('invoice_id', $invoiceId)->where('status', 'pending_payment')->first();
        if ($request !== null) {
            $this->start($request);
        }
    }

    public function start(ServiceRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            $request = $this->requests->move($request, 'applying');
            ApplyPlanChange::dispatch((string) $request->organization_id, (string) $request->id)->afterCommit();
        });
    }

    /**
     * Cambia el paquete en el proveedor y, si lo confirma, el plan en el sistema.
     *
     * @return 'done'|'retry'|'attention'
     */
    public function apply(ServiceRequest $request, bool $lastTry): string
    {
        $service = Service::query()->find($request->service_id);
        if ($request->status !== 'applying' || $service === null) {
            return 'done';
        }
        $plan = $request->toPlan;
        if ($request->direction === 'downgrade' && in_array($service->status, ['cancelled', 'terminated'], true)) {
            $this->requests->move($request, 'cancelled'); // el servicio ya no existe y no se cobró nada

            return 'done';
        }
        if (! in_array($service->status, ['active', 'suspended'], true)) {
            return $this->attention($request, 'El servicio está '.$service->status.': no se cambió el plan.');
        }
        $accounts = HostingAccount::query()->where('service_id', $service->id)->whereIn('status', ['active', 'suspended'])->get();
        $spec = HostingPackageSpec::query()->where('product_id', $plan->product_id)->first();
        $whm = $accounts->count() === 1 && $spec !== null ? $this->gateways->whmForOrg((string) $request->organization_id) : null;
        if ($whm === null) {
            return $this->attention($request, 'Este servicio no se cambia automáticamente. Cámbielo en el proveedor y pulse «Ya lo cambié».');
        }
        $account = $accounts->first();
        if (($reason = $this->doesNotFit($account, $spec)) !== null) {
            return $this->attention($request, $reason);
        }
        try {
            $result = $whm->changePackage((string) $account->username, (string) $spec->whm_package);
        } catch (Throwable $e) {
            report($e);
            $result = ['ok' => false, 'error' => 'whm_request_failed'];
        }
        if (! $result['ok']) {
            $error = (string) ($result['error'] ?? 'error desconocido');
            // Repetir es seguro: pedir el mismo paquete dos veces no cambia nada.
            return ! $lastTry && Str::startsWith($error, 'whm_') ? 'retry' : $this->attention($request, 'WHM no hizo el cambio: '.$error.'.');
        }
        $this->complete($request, $spec->disk_mb);

        return 'done';
    }

    /** El plan ya cambió en el proveedor: actualiza servicio, precio de renovación y cuota. */
    public function complete(ServiceRequest $request, ?int $diskMb = null): ServiceRequest
    {
        return DB::transaction(function () use ($request, $diskMb): ServiceRequest {
            $service = Service::query()->with(['product', 'plan'])->lockForUpdate()->findOrFail($request->service_id);
            $plan = Plan::query()->withTrashed()->with('product')->findOrFail($request->to_plan_id);
            $request = $this->requests->move($request, 'completed');
            $before = $service->only(['product_id', 'plan_id', 'label']);
            $old = $service->plan === null ? null : $service->product?->name.' · '.$service->plan->name;
            $service->forceFill(['product_id' => $plan->product_id, 'plan_id' => $plan->id] + ($service->label === $old ? ['label' => $plan->product->name.' · '.$plan->name] : []))->save();
            foreach (Subscription::query()->where('service_id', $service->id)->whereIn('status', ['active', 'paused'])->get() as $sub) {
                $sub->forceFill(['price_minor' => $request->new_price_minor])->save();
            }
            if ($diskMb !== null) {
                HostingAccount::query()->where('service_id', $service->id)->whereIn('status', ['active', 'suspended'])->get()->each(fn (HostingAccount $a) => $a->forceFill(['disk_quota_mb' => $diskMb])->save());
            }
            $this->audit->record('service.plan_changed', 'service', (string) $service->id, $before, $service->only(['product_id', 'plan_id', 'label']),
                ['service_request_id' => $request->id, 'direction' => $request->direction, 'new_price_minor' => $request->new_price_minor], $service->customer_id);

            return $request;
        });
    }

    /** Precio y nombre para facturar un periodo que empieza cuando el cambio ya rige. @return array{price_minor: int, label: string}|null */
    public static function renewalTerms(string $serviceId, string $periodStart): ?array
    {
        $request = ServiceRequest::query()->with('toPlan.product')->where('service_id', $serviceId)->where('type', 'plan_change')
            ->whereIn('status', ['scheduled', 'applying', 'needs_attention'])->where('effective_on', '<=', $periodStart)->first();

        return $request === null ? null : ['price_minor' => $request->new_price_minor, 'label' => $request->toPlan->product->name.' · '.$request->toPlan->name];
    }

    private function pay(ServiceRequest $request, string $idempotencyKey, ?string $payerEmail): string
    {
        return $this->cards->start(Invoice::query()->findOrFail($request->invoice_id), (string) $request->customer_id, $idempotencyKey, $payerEmail)['redirect_url'];
    }

    private function attention(ServiceRequest $request, string $error): string
    {
        $request = $this->requests->move($request, 'needs_attention', ['last_error' => $error]);
        $this->requests->toStaff($request, 'orders.provisioning_run.create', 'Cambiar el plan de '.$request->service->code, $error.($request->direction === 'upgrade' ? ' El cliente ya pagó la diferencia.' : ''));

        return 'attention';
    }

    /** RN-SRV-030. */
    private function assertChangeable(Service $service): Subscription
    {
        $problem = static fn (string $code, string $message, array $extra = []): ProblemException => new ProblemException(409, $code, $message, $extra);
        if (! $this->settings->bool('portal.actions.plan_change.enabled', true)) {
            throw $problem('action_disabled', 'El cambio de plan en línea no está disponible. Escríbanos.');
        }
        $sub = Subscription::query()->where('service_id', $service->id)->where('status', 'active')->first();
        if ($service->status !== 'active' || $sub === null || $service->plan_id === null || ! Cycle::isRecurring($sub->cycle) || $service->commercial_due_date === null) {
            throw $problem('service_not_eligible', 'El plan solo se puede cambiar en un servicio activo con renovación.');
        }
        if ($this->requests->open((string) $service->id) !== null) {
            throw $problem('request_open', 'Este servicio ya tiene una solicitud en curso.');
        }
        if (($invoice = $this->requests->unpaidInvoice((string) $service->id)) !== null) {
            throw $problem('invoice_unpaid', 'Primero pague la factura pendiente de este servicio.', $invoice->status === 'draft' ? [] : ['invoice_id' => (string) $invoice->id]);
        }
        if ($service->commercial_due_date->lte(today())) {
            throw $problem('service_expired', 'El servicio venció. Renuévelo antes de cambiar de plan.');
        }

        return $sub;
    }

    /** Planes en venta de la misma categoría, marca, ciclo y moneda. @return \Illuminate\Support\Collection<int, Plan> */
    private function targets(Service $service, Subscription $sub): \Illuminate\Support\Collection
    {
        $today = now()->toDateString();

        return Plan::query()->with('product')->where('cycle', $sub->cycle)->where('is_active', true)->where('id', '<>', $service->plan_id)
            ->whereHas('product', fn ($q) => $q->where('category_id', $service->product?->category_id)->where('is_active', true)->where('sellable_online', true)->where('requires_contract', false)
                ->where(fn ($b) => $b->whereNull('brand_id')->orWhere('brand_id', $service->brand_id)))
            ->whereExists(fn ($q) => $q->from('product_listings as l')->whereColumn('l.product_id', 'plans.product_id')->where('l.brand_id', $service->brand_id)->where('l.sellable_online', true)->whereNull('l.deleted_at')
                ->where(fn ($w) => $w->whereNull('l.visible_from')->orWhere('l.visible_from', '<=', $today))->where(fn ($w) => $w->whereNull('l.visible_until')->orWhere('l.visible_until', '>', $today)))
            ->orderBy('created_at')->get();
    }

    /** RN-SRV-031: enteros en céntimos; el IGV se calcula al final sobre la diferencia. @return array<string, mixed>|null */
    private function quote(Service $service, Subscription $sub, Plan $plan): ?array
    {
        $currency = trim((string) $sub->currency);
        $price = $this->prices->current((string) $plan->id, $currency)?->price_minor;
        if ($price === null || $price < 1) {
            return null;
        }
        $quantity = (string) $sub->quantity;
        $due = CarbonImmutable::parse($service->commercial_due_date->toDateString());
        $total = (int) $due->subMonthsNoOverflow(Cycle::MONTHS[$sub->cycle])->diffInDays($due);
        $left = (int) CarbonImmutable::today()->diffInDays($due);
        $credit = intdiv(OrderTotals::lineAmount($quantity, (int) $sub->price_minor) * $left, $total);
        $charge = intdiv(OrderTotals::lineAmount($quantity, (int) $price) * $left, $total);
        $upgrade = $price > $sub->price_minor;
        $difference = $upgrade ? max(1, $charge - $credit) : 0;
        $spec = HostingPackageSpec::query()->where('product_id', $plan->product_id)->first();
        $account = HostingAccount::query()->where('service_id', $service->id)->first();
        $tax = $this->taxed($service) ? OrderTotals::tax($difference, $this->invoices->taxRate()['rate_percent']) : 0;

        return [
            'plan_id' => (string) $plan->id, 'name' => $plan->product->name.' · '.$plan->name, 'description' => $plan->product->description, 'cycle' => $plan->cycle, 'currency' => $currency,
            'disk_mb' => $spec?->disk_mb, 'direction' => $upgrade ? 'upgrade' : 'downgrade', 'new_price_minor' => (int) $price, 'current_price_minor' => (int) $sub->price_minor,
            'days_left' => $left, 'days_total' => $total, 'credit_minor' => $credit, 'charge_minor' => $charge, 'difference_minor' => $difference, 'tax_minor' => $tax, 'total_minor' => $difference + $tax,
            'effective_on' => $upgrade ? now()->toDateString() : $due->toDateString(), 'blocked_reason' => $account !== null && $spec !== null ? $this->doesNotFit($account, $spec) : null,
        ];
    }

    /** RN-SRV-032. */
    private function doesNotFit(HostingAccount $account, HostingPackageSpec $spec): ?string
    {
        return $spec->disk_mb !== null && $account->disk_used_mb !== null && $account->disk_used_mb > $spec->disk_mb
            ? 'Usa '.number_format($account->disk_used_mb / 1024, 1).' GB y ese plan permite '.number_format($spec->disk_mb / 1024, 1).' GB. Libere espacio primero.' : null;
    }

    private function taxed(Service $service): bool
    {
        return ! (DB::table('customers')->where('id', $service->customer_id)->value('tax_treatment') === 'export' && $service->product?->export_eligible);
    }

    private function quoteHours(): int
    {
        return max(1, $this->settings->int('services.plan_change.quote_hours', 24));
    }
}
