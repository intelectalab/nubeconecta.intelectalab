<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Shared\Settings\SettingsReader;

/**
 * docs/03 §32, RN-TEN-010: `cancelled` tras `tenancy.offboarding.export_retention_days`
 * → `closed`. La exportación de datos es del Tramo 3; aquí solo se cierra.
 */
final class CloseCancelledTenants extends LifecycleJob
{
    public function handle(TransitionTenantAccount $transition, SettingsReader $settings): int
    {
        $cutoff = now()->subDays(max(0, $settings->int('tenancy.offboarding.export_retention_days', 30)));
        $query = $this->candidates()->where('status', 'cancelled')
            ->whereNotNull('cancelled_at')->where('cancelled_at', '<=', $cutoff);

        return $this->transitionEach($query, fn () => ['to' => 'closed', 'reason' => 'Fin del plazo de exportación'], $transition);
    }
}
