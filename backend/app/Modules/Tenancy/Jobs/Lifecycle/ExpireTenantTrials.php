<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Models\TenantAccount;
use Illuminate\Support\Facades\DB;

/**
 * RN-TEN-008: la prueba vence por `tenant_accounts.trial_ends_at`. Si el inquilino
 * ya pagó (factura pagada del operador), o su plan es gratuito, pasa a `active`;
 * si no, a `past_due`.
 */
final class ExpireTenantTrials extends LifecycleJob
{
    public function handle(TransitionTenantAccount $transition): int
    {
        $query = $this->candidates()->where('status', 'trial')
            ->whereNotNull('trial_ends_at')->where('trial_ends_at', '<=', now());

        return $this->transitionEach($query, function (TenantAccount $a): array {
            return $this->isPaid($a)
                ? ['to' => 'active', 'reason' => 'Fin de la prueba con el plan pagado']
                : ['to' => 'past_due', 'reason' => 'Fin de la prueba sin pago'];
        }, $transition);
    }

    private function isPaid(TenantAccount $a): bool
    {
        if ($a->saas_plan_id !== null
            && (int) DB::table('saas_plans')->where('id', $a->saas_plan_id)->value('price_minor') === 0) {
            return true;   // plan gratuito: no hay nada que cobrar
        }

        return $a->operator_customer_id !== null
            && DB::table('invoices')->where('customer_id', $a->operator_customer_id)->where('status', 'paid')->exists();
    }
}
