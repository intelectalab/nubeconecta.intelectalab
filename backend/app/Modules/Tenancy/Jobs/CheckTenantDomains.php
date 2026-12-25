<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Services\TenantDomainVerifier;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Verifica periódicamente los dominios propios de los inquilinos pendientes de DNS
 * (M-TEN, máquina 34; RN-TEN-014). Toma los que no se revisan hace al menos
 * `tenancy.domains.dns_check_minutes` minutos, de TODAS las organizaciones (sin el
 * scope global; cada dominio ya lleva su `organization_id`). El subdominio de
 * plataforma no entra: nace `active`.
 */
final class CheckTenantDomains implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 3600;

    /** @return array{evaluated: int} */
    public function handle(TenantDomainVerifier $verifier, SettingsReader $settings): array
    {
        $minutes = max(1, $settings->int('tenancy.domains.dns_check_minutes', 15));
        $cutoff = CarbonImmutable::now()->subMinutes($minutes);
        $counts = ['evaluated' => 0];

        TenantDomain::query()
            ->withoutGlobalScope('organization')
            ->whereIn('kind', ['custom_portal', 'custom_panel', 'custom_site'])
            ->whereIn('status', ['pending_dns', 'verifying'])
            ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', $cutoff))
            ->orderBy('id')
            ->chunkById(200, function ($domains) use ($verifier, &$counts): void {
                foreach ($domains as $domain) {
                    $counts['evaluated']++;
                    $verifier->check($domain);
                }
            });

        return $counts;
    }
}
