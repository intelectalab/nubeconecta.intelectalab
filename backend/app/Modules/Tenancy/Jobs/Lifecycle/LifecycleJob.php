<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs\Lifecycle;

use App\Modules\Tenancy\Actions\InvalidTenantTransition;
use App\Modules\Tenancy\Actions\TransitionTenantAccount;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Shared\Organization\Platform;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;

/**
 * Base de los jobs del ciclo de vida del inquilino (docs/03 §32, RN-TEN-008/009/010).
 * Cada job filtra por el estado actual (idempotente) y cambia el estado SOLO con
 * TransitionTenantAccount (actor `system`). Una carrera que haga inválida la
 * transición se registra y se salta; el resto sigue.
 */
abstract class LifecycleJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    /** @return BuilderContract cuentas candidatas (sin el scope por organización). */
    protected function candidates(): BuilderContract
    {
        return TenantAccount::query()->withoutGlobalScope('organization');
    }

    /**
     * @param  callable(TenantAccount): ?array{to:string,reason:?string}  $decide  null = no transicionar
     * @return int cuentas transicionadas
     */
    protected function transitionEach(BuilderContract $query, callable $decide, TransitionTenantAccount $transition): int
    {
        // Escape del scope por organización: bajo RLS (T-45) debe correr en crossOrg,
        // que fija el GUC para la lectura de candidatos, las consultas de los callbacks
        // y las escrituras de la acción. Es inerte mientras RLS no esté activo.
        return Platform::crossOrg(function () use ($query, $decide, $transition): int {
            $done = 0;
            foreach ($query->orderBy('id')->get() as $account) {
                $verdict = $decide($account);
                if ($verdict === null) {
                    continue;
                }
                try {
                    $transition($account, $verdict['to'], ['reason' => $verdict['reason'], 'actor_type' => 'system']);
                    $done++;
                } catch (InvalidTenantTransition $e) {
                    Log::info('tenancy.lifecycle.skipped', ['account' => $account->id, 'to' => $verdict['to'], 'why' => $e->getMessage()]);
                }
            }

            return $done;
        });
    }
}
