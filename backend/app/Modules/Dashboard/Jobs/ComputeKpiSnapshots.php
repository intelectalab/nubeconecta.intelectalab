<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Jobs;

use App\Modules\Dashboard\Services\KpiCatalog;
use App\Modules\Dashboard\Services\KpiSnapshotComputer;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * ComputeKpiSnapshots (DSH, docs/14): recorre las organizaciones y escribe en kpi_snapshots el valor de cada
 * indicador activo (UPSERT: recalcular reemplaza, no duplica). Con $force calcula todo de inmediato; sin él solo
 * lo que toca según dashboard.calculation.intraday_minutes y dashboard.calculation.daily_time (el scheduler lo
 * invoca con frecuencia corta y el propio job decide qué frecuencias vencieron).
 */
final class ComputeKpiSnapshots implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 600;

    /**
     * @param  list<string>|null  $codes  limitar a estos indicadores
     * @param  string|null  $organizationId  limitar a una organización
     * @param  string|null  $asOf  fecha de cálculo (YYYY-MM-DD); por defecto hoy
     */
    public function __construct(
        public readonly bool $force = false,
        public readonly ?array $codes = null,
        public readonly ?string $organizationId = null,
        public readonly ?string $asOf = null,
    ) {}

    /** @return array<string, int> filas escritas por organización */
    public function handle(CurrentOrganization $org, KpiCatalog $catalog): array
    {
        $now = CarbonImmutable::now();
        $asOf = $this->asOf !== null ? CarbonImmutable::parse($this->asOf) : $now;
        $result = [];

        $orgs = DB::table('organizations')->whereNull('deleted_at')
            ->when($this->organizationId, fn ($q, $id) => $q->where('id', $id))->pluck('id');
        foreach ($orgs as $orgId) {
            $org->set((string) $orgId);
            $settings = new SettingsReader($org);
            $frequencies = $this->force ? ['intraday', 'daily', 'monthly'] : $this->dueFrequencies((string) $orgId, $settings, $now);
            if ($frequencies === []) {
                continue;
            }
            $catalog->sync((string) $orgId);
            $result[(string) $orgId] = (new KpiSnapshotComputer($org))->compute($asOf, $frequencies, $this->codes);
        }

        return $result;
    }

    /** @return list<string> */
    private function dueFrequencies(string $orgId, SettingsReader $settings, CarbonImmutable $now): array
    {
        $due = [];
        $last = fn (array $freqs) => DB::table('kpi_snapshots as s')->join('kpi_definitions as d', 'd.id', '=', 's.kpi_definition_id')
            ->where('s.organization_id', $orgId)->whereIn('d.frequency', $freqs)->max('s.computed_at');

        $lastIntraday = $last(['intraday']);
        $minutes = max(1, $settings->int('dashboard.calculation.intraday_minutes', 60));
        if ($lastIntraday === null || CarbonImmutable::parse($lastIntraday)->addMinutes($minutes)->lte($now)) {
            $due[] = 'intraday';
        }

        [$h, $m] = array_pad(array_map('intval', explode(':', (string) $settings->get('dashboard.calculation.daily_time', '02:00'))), 2, 0);
        $dueAt = $now->setTime($h, $m);
        $lastDaily = $last(['daily', 'monthly']);
        if ($now->gte($dueAt) && ($lastDaily === null || CarbonImmutable::parse($lastDaily)->lt($dueAt))) {
            array_push($due, 'daily', 'monthly');
        }

        return $due;
    }
}
