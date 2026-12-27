<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Modules\Domains\Services\DomainRegistrationService;
use App\Modules\Domains\Services\DomainTransferService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Red de seguridad: ningún dominio pagado se queda sin registrar ni trasladar por una cola caída. */
final class ResumeDomainRegistrations implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 900;

    public function handle(DomainRegistrationService $registrations, DomainTransferService $transfers, CurrentOrganization $organization): void
    {
        foreach (DB::table('organizations')->pluck('id') as $id) {
            foreach ($organization->runAs((string) $id, fn (): array => [...$registrations->stalled(), ...$transfers->stalled()]) as $item) {
                RegisterPurchasedDomain::dispatch((string) $id, $item);
            }
        }
    }
}
