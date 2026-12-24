<?php

declare(strict_types=1);

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Services\OnlineDraftService;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** Sin organización reparte un trabajo por cada una: cada inquilino cobra con su propia pasarela. */
final class ReviewOnlineDrafts implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 900;

    public function __construct(private readonly ?string $organizationId = null) {}

    public function uniqueId(): string
    {
        return $this->organizationId ?? 'all';
    }

    public function handle(CurrentOrganization $organization): void
    {
        if ($this->organizationId !== null) {
            $organization->runAs($this->organizationId, fn () => app(OnlineDraftService::class)->review());

            return;
        }
        $ids = Platform::crossOrg(fn () => DB::table('invoices')->whereIn('status', ['draft', 'issued', 'partially_paid', 'overdue'])
            ->whereRaw("custom->>'issue_on_payment' = 'true'")->distinct()->pluck('organization_id'));
        foreach ($ids as $id) {
            self::dispatch((string) $id)->onQueue('billing');
        }
    }
}
