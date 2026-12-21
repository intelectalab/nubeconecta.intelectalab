<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Shared\Settings\SettingsReader;

/** docs/03 §32: `suspended` por más de `tenancy.suspended_to_cancel_days` → `cancelled`. */
final class CancelSuspendedTenants extends LifecycleJob
{
    public function handle(TransitionTenantAccount $transition, SettingsReader $settings): int
    {
        $cutoff = now()->subDays(max(0, $settings->int('tenancy.suspended_to_cancel_days', 30)));
        $query = $this->candidates()->where('status', 'suspended')
            ->whereNotNull('suspended_at')->where('suspended_at', '<=', $cutoff);

        return $this->transitionEach($query, fn () => ['to' => 'cancelled', 'reason' => 'Suspensión vencida'], $transition);
    }
}
