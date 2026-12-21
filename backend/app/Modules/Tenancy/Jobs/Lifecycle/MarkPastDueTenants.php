<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Models\TenantAccount;
use Illuminate\Support\Facades\DB;

/**
 * RN-TEN-008: una cuenta `active` cuya factura de la suscripción venció sin pagarse
 * pasa a `past_due`. Si la cuenta aún no tiene cliente facturable (alta manual del
 * operador), se usa como respaldo la fecha de renovación `saas_renewal_date`.
 */
final class MarkPastDueTenants extends LifecycleJob
{
    public function handle(TransitionTenantAccount $transition): int
    {
        $today = now()->toDateString();

        return $this->transitionEach($this->candidates()->where('status', 'active'), function (TenantAccount $a) use ($today): ?array {
            return $this->overdue($a, $today)
                ? ['to' => 'past_due', 'reason' => 'Vencimiento sin pago']
                : null;
        }, $transition);
    }

    private function overdue(TenantAccount $a, string $today): bool
    {
        if ($a->operator_customer_id !== null) {
            return DB::table('invoices')->where('customer_id', $a->operator_customer_id)
                ->whereIn('status', ['issued', 'partially_paid', 'overdue'])
                ->where('balance_minor', '>', 0)
                ->whereDate('due_date', '<', $today)->exists();
        }
        if ($a->tenant_organization_id === null) {
            return false;
        }
        $renewal = DB::table('organizations')->where('id', $a->tenant_organization_id)->value('saas_renewal_date');

        return $renewal !== null && $renewal < $today;
    }
}
