<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\PaymentService;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Services\TenantBillingService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * "Mi suscripción" del inquilino (M-TEN, Fase 2). El usuario autenticado es staff
 * de la organización inquilina; su cuenta de suscripción vive en la operadora.
 * Resuelve la cuenta SOLO por la organización del propio usuario (sin fuga entre
 * inquilinos) y expone su plan, estado y facturas, y permite pagarlas por
 * Mercado Pago. Gateado por user.type:staff + permiso billing.invoice.view.
 */
final class MySubscriptionController
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly TenantBillingService $billing,
        private readonly CardPaymentService $cards,
        private readonly AuditLogger $audit,
    ) {}

    /** GET /admin/my-subscription */
    public function show(): JsonResponse
    {
        $account = $this->account();

        // Consumo y topes efectivos (plan + complementos) del propio INQUILINO, para que
        // vea qué puede crear antes de toparse con plan_limit_reached (H3). Se calcula AQUÍ,
        // con el contexto aún fijado en la org del inquilino (así lo resolvió account()), y
        // NO después de set(operadora): usage() cuenta users/customers/services/brands del
        // inquilino y, bajo RLS (T-45), fijar la operadora los filtraría a 0. Es el mismo
        // contexto en que corre assertCanAdd. OJO: son de tenant_organization_id, no de
        // $account->organization_id (la operadora dueña de la cuenta).
        $planLimits = app(\App\Shared\Organization\PlanLimits::class);
        $usage = $planLimits->usage($account->tenant_organization_id);
        $limits = $planLimits->limits($account->tenant_organization_id);
        $renewalDate = DB::table('organizations')->where('id', $account->tenant_organization_id)->value('saas_renewal_date');

        // La disponibilidad del pago en línea (medio card_gateway + pasarela) y las facturas
        // viven en la OPERADORA; se consultan con su contexto. Si se consultara en el del
        // inquilino, card_payment_available saldría siempre false.
        $this->organization->set($account->organization_id);

        $plan = $account->saas_plan_id === null ? null
            : \App\Modules\Tenancy\Models\SaasPlan::query()->withoutGlobalScope('organization')->find($account->saas_plan_id);

        // Planes a los que el inquilino puede cambiarse (activos de la operadora), para el selector.
        $availablePlans = \App\Modules\Tenancy\Models\SaasPlan::query()->withoutGlobalScope('organization')
            ->where('organization_id', $account->organization_id)->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('price_minor')->get()
            ->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'price_minor' => $p->price_minor, 'currency' => $p->currency])
            ->all();

        $invoices = $account->operator_customer_id === null ? [] : Invoice::query()->withoutGlobalScope('organization')
            ->where('organization_id', $account->organization_id)
            ->where('customer_id', $account->operator_customer_id)
            ->where('status', '<>', 'void')
            ->orderByDesc('created_at')->limit(50)->get()
            ->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => $i->fullNumber(),
                'status' => $i->status,
                'issue_date' => $i->issue_date?->toDateString(),
                'due_date' => $i->due_date?->toDateString(),
                'total_minor' => $i->total_minor,
                'balance_minor' => $i->balance_minor,
                'currency' => trim((string) $i->currency),
                'payable' => in_array($i->status, PaymentService::OPEN_STATUSES, true) && $i->balance_minor > 0,
            ])->all();

        return response()->json(['data' => [
            'status' => $account->status,
            'billing_cycle' => $account->billing_cycle,
            'trial_ends_at' => $account->trial_ends_at?->toDateString(),
            'cancel_at' => $account->cancel_at?->toIso8601String(),
            'next_billing_date' => $renewalDate === null ? null : (string) $renewalDate,
            'subscribed' => $account->operator_service_id !== null,
            'usage' => $usage,
            'limits' => $limits,
            'plan' => $plan === null ? null : [
                'code' => $plan->code,
                'name' => $plan->name,
                'price_minor' => $plan->price_minor,
                'currency' => $plan->currency,
                // Soporte prioritario (RN-TEN-020): la pantalla lo muestra junto a los vencimientos del SLA.
                'priority_support' => in_array('priority_support', (array) $plan->features, true),
            ],
            'card_payment_available' => $this->cards->enabled(),
            'available_plans' => $availablePlans,
            'invoices' => $invoices,
        ]]);
    }

    /** POST /admin/my-subscription/subscribe — el inquilino inicia su suscripción al terminar la prueba. Idempotente. */
    public function subscribe(): JsonResponse
    {
        $account = $this->account();
        $result = $this->billing->subscribe($account);
        $this->organization->set($account->tenant_organization_id);   // restaura el contexto del inquilino

        return response()->json(['data' => [
            'subscribed' => true,
            'invoice_id' => $result['invoice']?->id,
            'balance_minor' => $result['invoice']?->balance_minor,
        ]], 201);
    }

    /** POST /admin/my-subscription/pay — inicia el cobro con tarjeta de la factura pendiente. */
    public function pay(Request $request): JsonResponse
    {
        $account = $this->account();
        if ($account->operator_customer_id === null) {
            throw new ProblemException(409, 'no_subscription', 'Aún no tiene una suscripción con facturas por pagar.');
        }

        // El cobro corre en el contexto de la operadora (donde viven la factura, el
        // medio de pago y el cliente). El usuario sigue siendo staff del inquilino.
        $this->organization->set($account->organization_id);

        $invoice = Invoice::query()->withoutGlobalScope('organization')
            ->where('organization_id', $account->organization_id)
            ->where('customer_id', $account->operator_customer_id)
            ->whereIn('status', PaymentService::OPEN_STATUSES)
            ->where('balance_minor', '>', 0)
            ->orderByDesc('created_at')->first();
        if ($invoice === null) {
            throw new ProblemException(409, 'no_payable_invoice', 'No tiene facturas pendientes de pago.');
        }

        $key = trim((string) $request->header('Idempotency-Key')) ?: (string) Str::uuid();
        $result = $this->cards->start($invoice, $account->operator_customer_id, $key, $account->contact_email);

        return response()->json(['data' => [
            'invoice_id' => $invoice->id,
            'redirect_url' => $result['redirect_url'],
        ]], 201);
    }

    /**
     * PATCH /admin/tenancy/my-subscription — el inquilino cambia su plan (autoservicio, H4).
     * El plan nuevo (y sus límites) aplica de inmediato; el precio nuevo se cobra en la
     * próxima renovación, no se prorratea ni se cobra en el acto (decisión del operador).
     * No se baja a un plan cuyo tope sea menor que el consumo actual (RN-TEN-011, 422).
     */
    public function changePlan(Request $request): JsonResponse
    {
        $account = $this->account();
        $operatorId = (string) $account->organization_id;
        $data = $request->validate([
            'saas_plan_id' => ['required', 'uuid', Rule::exists('saas_plans', 'id')
                ->where(fn ($q) => $q->where('organization_id', $operatorId)->where('status', 'active')->whereNull('deleted_at'))],
        ]);

        // El guard no depende del contexto de organización (consulta por ids explícitos): seguro aquí.
        app(PlanLimits::class)->assertCanChangePlan($account->tenant_organization_id, $data['saas_plan_id']);

        $before = (string) $account->saas_plan_id;
        $account->forceFill(['saas_plan_id' => $data['saas_plan_id']])->save();
        // Espejo en la organización inquilina (fuente de verdad del tope: la cuenta).
        Organization::query()->withoutGlobalScope('organization')
            ->whereKey($account->tenant_organization_id)->update(['saas_plan_id' => $data['saas_plan_id'], 'updated_at' => now()]);
        $this->audit->record('tenant.plan_changed', 'tenant_account', $account->id,
            ['saas_plan_id' => $before], ['saas_plan_id' => $data['saas_plan_id']],
            ['actor_type' => 'tenant'], null, null, $operatorId);

        return response()->json(['data' => ['saas_plan_id' => $data['saas_plan_id']]]);
    }

    /**
     * POST /admin/tenancy/my-subscription/cancel — el inquilino programa la cancelación al
     * final del periodo pagado (H4). No cambia el estado ahora: fija `cancel_at` y el job
     * diario del ciclo de vida la aplica al llegar la fecha (lo que genera la exportación de
     * datos). El motivo es obligatorio. Reactivar/pagar deshace la cancelación programada.
     */
    public function cancel(Request $request): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $account = $this->account();
        if (! in_array($account->status, ['trial', 'active', 'past_due', 'suspended'], true)) {
            throw new ProblemException(409, 'not_cancellable', 'Tu suscripción no está en un estado que se pueda cancelar.');
        }

        // Fin del periodo pagado: la próxima fecha de cobro; si está en prueba, el fin de la prueba.
        $renewal = DB::table('organizations')->where('id', $account->tenant_organization_id)->value('saas_renewal_date');
        $cancelAt = $renewal !== null ? Carbon::parse((string) $renewal)->endOfDay()
            : ($account->trial_ends_at ?? now());

        $account->forceFill(['cancel_at' => $cancelAt, 'cancellation_reason' => $data['reason']])->save();
        $this->audit->record('tenant.cancel_scheduled', 'tenant_account', $account->id, null,
            ['cancel_at' => $cancelAt->toIso8601String()], ['actor_type' => 'tenant', 'reason' => $data['reason']],
            null, null, (string) $account->organization_id);

        return response()->json(['data' => ['status' => $account->status, 'cancel_at' => $cancelAt->toIso8601String()]]);
    }

    /**
     * GET /admin/my-subscription/invoices/{id}/document — descarga el comprobante de una
     * factura de la propia suscripción (HTML imprimible o PDF con ?format=pdf). La factura
     * vive en la operadora y se acota SIEMPRE al cliente de este inquilino: una factura de
     * otro cliente/inquilino responde 404. Reusa el renderizador de Billing (igual que el portal).
     */
    public function document(Request $request, string $id, InvoiceService $invoices): Response
    {
        $account = $this->account();
        if ($account->operator_customer_id === null) {
            throw ProblemException::notFound();
        }

        $this->organization->set($account->organization_id);
        $invoice = Invoice::query()->withoutGlobalScope('organization')
            ->where('organization_id', $account->organization_id)
            ->where('customer_id', $account->operator_customer_id)
            ->where('status', '<>', 'draft')
            ->whereKey($id)
            ->firstOr(fn () => throw ProblemException::notFound());

        if ($request->query('format') === 'pdf') {
            return InvoiceController::renderPdf($invoices, $invoice);
        }

        return InvoiceController::render($invoices, $invoice, $request->boolean('download'));
    }

    /** La cuenta del inquilino del usuario autenticado (su propia organización). */
    private function account(): TenantAccount
    {
        return TenantAccount::query()->withoutGlobalScope('organization')
            ->where('tenant_organization_id', $this->organization->id())
            ->firstOr(fn () => throw ProblemException::notFound());
    }
}
