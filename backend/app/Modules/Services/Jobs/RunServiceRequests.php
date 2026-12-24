<?php

declare(strict_types=1);

namespace App\Modules\Services\Jobs;

use App\Modules\Services\Models\ServiceRequest;
use App\Modules\Services\Services\CancellationService;
use App\Modules\Services\Services\PlanChangeService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Solicitudes de los clientes que llegaron a su fecha: aplica las bajadas de plan y las cancelaciones
 * programadas. También retoma los cambios que se quedaron a medias por una cola caída.
 */
final class RunServiceRequests implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 900;

    public function handle(CurrentOrganization $organization): void
    {
        $rows = Platform::crossOrg(fn () => DB::table('service_requests')->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('status', 'scheduled')->where('effective_on', '<=', now()->toDateString()))
            ->orWhere(fn ($w) => $w->where('status', 'applying')->where('updated_at', '<', now()->subHours(3))))->orderBy('created_at')->limit(500)->get(['id', 'organization_id']));
        foreach ($rows as $row) {
            try {
                $organization->runAs((string) $row->organization_id, function () use ($row): void {
                    $request = ServiceRequest::query()->with('service')->findOrFail($row->id);
                    if ($request->status === 'applying') {
                        $request->touch();
                        ApplyPlanChange::dispatch((string) $request->organization_id, (string) $request->id);
                    } elseif ($request->type === 'cancellation') {
                        app(CancellationService::class)->execute($request);
                    } else {
                        app(PlanChangeService::class)->start($request);
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
