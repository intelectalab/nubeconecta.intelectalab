<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Jobs\Lifecycle\CancelSuspendedTenants;
use App\Modules\Tenancy\Jobs\Lifecycle\CloseCancelledTenants;
use App\Modules\Tenancy\Jobs\Lifecycle\ExpireTenantTrials;
use App\Modules\Tenancy\Jobs\Lifecycle\MarkPastDueTenants;
use App\Modules\Tenancy\Jobs\Lifecycle\SuspendPastDueTenants;
use App\Shared\Settings\SettingsReader;
use Illuminate\Console\Command;

/**
 * Orquestador diario del ciclo de vida del inquilino (docs/03 §32, RN-TEN-008/009/010).
 * Corre en orden los cinco jobs de `Jobs/Lifecycle`; cada uno es idempotente y cambia
 * el estado solo con TransitionTenantAccount. Una cuenta que entra en mora hoy no se
 * suspende hoy (la gracia cuenta desde `past_due_since`).
 * `tenancy:expire-subscriptions` se conserva como alias del nombre anterior.
 */
final class ExpireSubscriptionsCommand extends Command
{
    protected $signature = 'tenancy:run-lifecycle';

    protected $aliases = ['tenancy:expire-subscriptions'];

    protected $description = 'Ejecuta el ciclo de vida de los inquilinos: fin de prueba, mora, suspensión, cancelación y cierre';

    public function handle(TransitionTenantAccount $transition, SettingsReader $settings): int
    {
        $trials = (new ExpireTenantTrials)->handle($transition);
        $pastDue = (new MarkPastDueTenants)->handle($transition);
        $suspended = (new SuspendPastDueTenants)->handle($transition, $settings);
        $cancelled = (new CancelSuspendedTenants)->handle($transition, $settings);
        $closed = (new CloseCancelledTenants)->handle($transition, $settings);

        $this->info("Pruebas vencidas: {$trials} · En mora: {$pastDue} · Suspendidos: {$suspended} · Cancelados: {$cancelled} · Cerrados: {$closed}");

        return self::SUCCESS;
    }
}
