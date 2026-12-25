<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Modules\Domains\Services\DomainTransferService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Sigue los traslados de dominio en trámite hasta que llegan o el registrador los cancela. */
final class CheckDomainTransfers implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 1800;

    public function handle(DomainTransferService $transfers, CurrentOrganization $organization): void
    {
        $ids = Platform::crossOrg(fn () => DB::table('domain_operations')->where('type', 'transfer_in')->where('status', 'sent')->distinct()->pluck('organization_id'));
        foreach ($ids as $id) {
            $organization->runAs((string) $id, fn () => $transfers->checkPending());
        }
    }
}
