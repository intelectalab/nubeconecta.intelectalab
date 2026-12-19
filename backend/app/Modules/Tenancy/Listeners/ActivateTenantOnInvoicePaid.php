<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Identity\Models\Organization;
use App\Modules\Services\Models\Subscription;
use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Models\TenantAccount;
use Illuminate\Support\Facades\DB;

/**
 * Al pagarse una factura de la suscripción SaaS (InvoicePaid), activa al
 * inquilino: pone su cuenta en `active`, y en su organización fija
 * saas_status=active y saas_renewal_date = próxima fecha de facturación de la
 * suscripción. Registra el cambio en el historial (solo inserción). Si la
 * factura no corresponde a un inquilino, no hace nada.
 */
final class ActivateTenantOnInvoicePaid
{
    public function handle(InvoicePaid $event): void
    {
        $account = TenantAccount::query()->withoutGlobalScope('organization')
            ->where('organization_id', $event->organizationId)
            ->where('operator_customer_id', $event->customerId)
            ->first();
        if ($account === null) {
            return;   // factura de un cliente normal, no de un inquilino
        }

        $renewal = $account->operator_service_id !== null
            ? Subscription::query()->withoutGlobalScope('organization')
                ->where('service_id', $account->operator_service_id)->orderByDesc('created_at')->value('next_invoice_date')
            : null;

        $invoiceNumber = Invoice::query()->withoutGlobalScope('organization')->whereKey($event->invoiceId)->value('number');
        $reason = 'Pago de la suscripción'.($invoiceNumber !== null ? " (comprobante {$invoiceNumber})" : '');

        DB::transaction(function () use ($account, $renewal, $reason): void {
            // Toda transición pasa por la acción única (trial/past_due/suspended → active).
            if (in_array($account->status, ['trial', 'past_due', 'suspended'], true)) {
                app(TransitionTenantAccount::class)($account, 'active', ['reason' => $reason, 'actor_type' => 'system']);
            }
            // La fecha de renovación es dato de la suscripción, no del estado.
            if ($account->tenant_organization_id !== null) {
                Organization::query()->withoutGlobalScope('organization')->whereKey($account->tenant_organization_id)
                    ->update(['saas_renewal_date' => $renewal, 'updated_at' => now()]);
            }
        });
    }
}
