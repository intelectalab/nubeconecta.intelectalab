<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;

/**
 * H4: cancelación programada por el propio inquilino al final del periodo pagado.
 * Cuando llega `cancel_at`, la cuenta (en trial/active/past_due/suspended) pasa a
 * `cancelled` (lo que dispara la exportación de datos del offboarding). Idempotente:
 * `cancel_at` se borra al reactivar y la cuenta ya cancelada no vuelve a entrar.
 */
final class CancelScheduledTenants extends LifecycleJob
{
    public function handle(TransitionTenantAccount $transition): int
    {
        $query = $this->candidates()
            ->whereNotNull('cancel_at')->where('cancel_at', '<=', now())
            ->whereIn('status', ['trial', 'active', 'past_due', 'suspended']);

        return $this->transitionEach(
            $query,
            fn ($account) => ['to' => 'cancelled', 'reason' => $account->cancellation_reason ?? 'Cancelación programada por el inquilino'],
            $transition,
        );
    }
}
