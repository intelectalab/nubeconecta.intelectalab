<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Shared\Settings\SettingsReader;

/** RN-TEN-009: `past_due` con la gracia (`tenancy.past_due_grace_days`) cumplida → `suspended`. */
final class SuspendPastDueTenants extends LifecycleJob
{
    public function handle(TransitionTenantAccount $transition, SettingsReader $settings): int
    {
        $cutoff = now()->subDays(max(0, $settings->int('tenancy.past_due_grace_days', 7)));
        $query = $this->candidates()->where('status', 'past_due')
            ->whereNotNull('past_due_since')->where('past_due_since', '<=', $cutoff);

        return $this->transitionEach($query, fn () => ['to' => 'suspended', 'reason' => 'Mora sin pago tras la gracia'], $transition);
    }
}
