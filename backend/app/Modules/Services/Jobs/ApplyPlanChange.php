<?php

declare(strict_types=1);

namespace App\Modules\Services\Jobs;

use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Services\Services\PlanChangeService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;

/** Aplica un cambio de plan en el proveedor; si no responde, vuelve a intentarlo antes de pedir ayuda. */
final class ApplyPlanChange implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    /** Minutos de espera antes de cada nuevo intento. */
    private const WAIT = [5, 15, 60];

    public function __construct(public readonly string $organizationId, public readonly string $requestId, public readonly int $round = 0) {}

    public function handle(PlanChangeService $changes, CurrentOrganization $organization): void
    {
        $organization->set($this->organizationId);
        $request = ServiceRequest::query()->find($this->requestId);
        if ($request !== null && $changes->apply($request, ! isset(self::WAIT[$this->round])) === 'retry') {
            self::dispatch($this->organizationId, $this->requestId, $this->round + 1)->delay(now()->addMinutes(self::WAIT[$this->round]));
        }
    }
}
