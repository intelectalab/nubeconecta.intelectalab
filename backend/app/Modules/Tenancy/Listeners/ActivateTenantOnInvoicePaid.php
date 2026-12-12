<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Listeners;

use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Identity\Models\Organization;
use App\Modules\Services\Models\Subscription;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Modules\Tenancy\Models\TenantLifecycleEvent;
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

        $fromStatus = $account->status;
        DB::transaction(function () use ($account, $renewal, $fromStatus, $event): void {
            $account->forceFill([
                'status' => 'active',
                'activated_at' => $account->activated_at ?? now(),
                'past_due_since' => null,
            ])->save();

            if ($account->tenant_organization_id !== null) {
                Organization::query()->withoutGlobalScope('organization')->whereKey($account->tenant_organization_id)
                    ->update([
                        'saas_status' => 'active',
                        'status' => 'active',
                        'saas_renewal_date' => $renewal,
                        'updated_at' => now(),
                    ]);
            }

            $invoiceNumber = Invoice::query()->withoutGlobalScope('organization')->whereKey($event->invoiceId)->value('number');
            $lifecycle = new TenantLifecycleEvent;
            $lifecycle->forceFill([
                'organization_id' => $account->organization_id,
                'tenant_account_id' => $account->id,
                'from_status' => $fromStatus,
                'to_status' => 'active',
                'reason' => 'Pago de la suscripción'.($invoiceNumber !== null ? " (comprobante {$invoiceNumber})" : ''),
                'actor_type' => 'system',
            ])->save();
        });
    }
}
