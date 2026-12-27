<?php

declare(strict_types=1);

namespace App\Modules\Domains\Jobs;

use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/** RN-DOM-017: borra las consultas más antiguas que `web_connector.whois.retention_days`; sin ese ajuste no borra nada. */
final class PurgeWhoisLookups implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(SettingsReader $settings, CurrentOrganization $organization): void
    {
        foreach (DB::table('organizations')->pluck('id') as $id) {
            $organization->set((string) $id);
            $days = $settings->get('web_connector.whois.retention_days');
            if (is_numeric($days) && (int) $days > 0) {
                DB::table('whois_lookups')->where('organization_id', $id)->where('created_at', '<', now()->subDays((int) $days))->delete();
            }
        }
    }
}
