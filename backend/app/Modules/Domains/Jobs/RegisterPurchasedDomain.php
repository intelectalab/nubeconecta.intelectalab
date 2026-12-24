<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Modules\Domains\Services\PaidDomainOrder;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Registra o traslada el dominio pagado; si el registrador no responde vuelve a intentarlo más tarde. */
final class RegisterPurchasedDomain implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    /** Minutos de espera antes de cada nuevo intento. */
    private const WAIT = [5, 15, 60, 180];

    public function __construct(public readonly string $organizationId, public readonly string $itemId, public readonly int $round = 0) {}

    public function handle(CurrentOrganization $organization): void
    {
        $organization->set($this->organizationId);
        try {
            $result = PaidDomainOrder::for($this->itemId)->attempt($this->itemId);
        } catch (ProblemException $e) {
            Log::warning('domain.registration.skipped', ['item' => $this->itemId, 'reason' => $e->getMessage()]);

            return;
        }
        if (in_array($result['state'], ['retry', 'busy'], true) && isset(self::WAIT[$this->round])) {
            self::dispatch($this->organizationId, $this->itemId, $this->round + 1)->delay(now()->addMinutes(self::WAIT[$this->round]));
        }
    }
}
