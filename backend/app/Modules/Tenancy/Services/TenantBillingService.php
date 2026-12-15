<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Catalog\Models\Plan;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderService;
use App\Modules\Services\Models\Service;
use App\Modules\Services\Services\ServiceLifecycle;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;

/**
 * Cobro de la suscripción SaaS de un inquilino (M-TEN, Fase 2). Reutiliza el
 * flujo de venta del operador: crea un Cliente que representa al inquilino en la
 * organización operadora, le levanta un Servicio recurrente del plan de catálogo
 * mapeado (ver TenancyBillingSeeder) y emite la primera factura. El cobro con
 * tarjeta y la activación al pagar los resuelven CardPaymentService y el oyente
 * ActivateTenantOnInvoicePaid (sobre InvoicePaid).
 *
 * Todo corre en el contexto de la organización OPERADORA (donde viven las cuentas
 * de inquilino y el catálogo). Es idempotente por cuenta.
 */
final class TenantBillingService
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly CustomerService $customers,
        private readonly OrderService $orders,
        private readonly ServiceLifecycle $lifecycle,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Cliente del inquilino en la organización operadora. Idempotente: si la
     * cuenta ya tiene `operator_customer_id` lo devuelve.
     */
    public function ensureOperatorCustomer(TenantAccount $account): Customer
    {
        $this->organization->set($account->organization_id);

        if ($account->operator_customer_id !== null) {
            return Customer::query()->findOrFail($account->operator_customer_id);
        }

        $brandId = DB::table('brands')->where('organization_id', $account->organization_id)->whereNull('deleted_at')
            ->orderBy('created_at')->value('id');
        if ($brandId === null) {
            throw new ProblemException(409, 'operator_brand_missing', 'La operadora no tiene una marca configurada para facturar la suscripción.');
        }

        $data = [
            'type' => 'company',
            'legal_name' => $account->legal_name,
            'country' => $account->country ?: 'PE',
            'currency' => $this->accountCurrency($account),
            'email' => $account->contact_email,
            'phone' => $account->contact_phone,
            'origin_brand_id' => $brandId,
        ];
        // El tipo de documento no se captura en el alta; con RUC (11 dígitos) se
        // factura, si no se emite boleta. Un documento inválido lo rechaza CustomerService.
        if ($account->tax_id !== null && preg_match('/^\d{11}$/', (string) $account->tax_id) === 1) {
            $data['tax_id_type'] = 'ruc';
            $data['tax_id'] = $account->tax_id;
        }

        $customer = $this->customers->createFromLead('tenant_account:'.$account->id, $data);
        $account->forceFill(['operator_customer_id' => $customer->id])->save();
        $this->audit->record('tenant.customer_linked', 'tenant_account', $account->id, null,
            ['operator_customer_id' => $customer->id], [], $customer->id, null, $account->organization_id);

        return $customer;
    }

    /**
     * Crea (o devuelve) la suscripción de facturación del inquilino: pedido del
     * plan de catálogo mapeado, servicio recurrente activo y primera factura
     * emitida. Idempotente: si la cuenta ya tiene `operator_service_id` devuelve
     * ese servicio y su última factura.
     *
     * @return array{service: Service, invoice: ?Invoice}
     */
    public function subscribe(TenantAccount $account): array
    {
        $this->organization->set($account->organization_id);

        if ($account->operator_service_id !== null) {
            $service = Service::query()->findOrFail($account->operator_service_id);

            return ['service' => $service, 'invoice' => $this->latestInvoiceFor($account)];
        }

        if ($account->saas_plan_id === null) {
            throw new ProblemException(409, 'tenant_plan_missing', 'El inquilino no tiene un plan asignado; asígnele uno antes de facturar.');
        }

        $plan = $this->resolveCatalogPlan($account);
        $customer = $this->ensureOperatorCustomer($account);

        // Sin transacción externa: OrderApproved es after-commit, así que el
        // servicio y la factura inicial los crean los oyentes al cerrar la
        // transacción de approve(). Cada paso es transaccional por su cuenta.
        $order = $this->orders->create([
            'customer_id' => $customer->id,
            'items' => [['plan_id' => $plan->id, 'quantity' => 1]],
        ], 'tenant-subscribe:'.$account->id);
        $this->orders->approve($order, null);

        $service = $this->serviceForOrder($order);
        if ($service === null) {
            throw new ProblemException(409, 'subscription_service_missing', 'No se generó el servicio de la suscripción.');
        }
        if ($service->status === 'pending') {
            $service = $this->lifecycle->transition($service, 'activate', 'Alta de la suscripción SaaS del inquilino', null, 'system');
        }

        $invoice = Invoice::query()->whereRaw("custom->>'order_id' = ?", [$order->id])->where('status', '<>', 'void')->first();
        if ($invoice !== null && $invoice->status === 'draft') {
            $invoice = $this->invoices->issue($invoice, null);
        }

        $account->forceFill(['operator_service_id' => $service->id])->save();
        $this->audit->record('tenant.subscribed', 'tenant_account', $account->id, null,
            ['operator_service_id' => $service->id, 'order_id' => $order->id, 'invoice_id' => $invoice?->id],
            [], $customer->id, null, $account->organization_id);

        return ['service' => $service, 'invoice' => $invoice];
    }

    /** Última factura (no anulada) del inquilino en la operadora, si tiene cliente. */
    public function latestInvoiceFor(TenantAccount $account): ?Invoice
    {
        if ($account->operator_customer_id === null) {
            return null;
        }

        return Invoice::query()->where('customer_id', $account->operator_customer_id)->where('status', '<>', 'void')
            ->orderByDesc('created_at')->first();
    }

    private function resolveCatalogPlan(TenantAccount $account): Plan
    {
        $saasPlan = $account->plan;
        if ($saasPlan === null) {
            throw new ProblemException(409, 'tenant_plan_missing', 'El inquilino no tiene un plan asignado; asígnele uno antes de facturar.');
        }
        $suffix = $account->billing_cycle === 'annual' ? 'A' : 'M';
        $code = "SAAS-{$saasPlan->code}-{$suffix}";
        $plan = Plan::query()->where('code', $code)->where('is_active', true)->first();
        if ($plan === null) {
            throw new ProblemException(409, 'saas_catalog_missing',
                "Falta el plan de catálogo {$code}. Ejecute el seeder de facturación SaaS (TenancyBillingSeeder).", ['code' => $code]);
        }

        return $plan;
    }

    private function serviceForOrder(Order $order): ?Service
    {
        return Service::query()->whereRaw("custom->'order'->>'order_id' = ?", [$order->id])->orderBy('created_at')->first();
    }

    private function accountCurrency(TenantAccount $account): string
    {
        $currency = $account->plan?->currency ?? 'PEN';

        return in_array($currency, ['PEN', 'USD'], true) ? $currency : 'PEN';
    }
}
