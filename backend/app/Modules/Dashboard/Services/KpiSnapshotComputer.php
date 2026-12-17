<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use App\Modules\Settings\Services\BusinessCalendar;
use App\Modules\Settings\Services\SettingsResolver;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Motor de cálculo de kpi_snapshots (DSH). Traduce cada KpiSpecs a un SELECT agregado filtrado por organización
 * y escribe una fila por (indicador, periodo, moneda) con UPSERT sobre la clave única: recalcular no duplica.
 * Los umbrales y ventanas salen de settings (dashboard.*, sales.lead.followup_alert_days), nunca del código.
 */
final class KpiSnapshotComputer
{
    public function __construct(private readonly CurrentOrganization $org) {}

    /**
     * Calcula los indicadores de la organización actual para el día $asOf y, los mensuales, para el mes y los
     * `dashboard.calculation.history_months` anteriores.
     *
     * @param  list<string>  $frequencies  intraday|daily|monthly
     * @param  list<string>|null  $codes  limitar a estos códigos
     * @return int filas escritas
     */
    public function compute(CarbonImmutable $asOf, array $frequencies = ['intraday', 'daily', 'monthly'], ?array $codes = null, bool $withPreviousDay = true): int
    {
        $orgId = $this->org->id();
        if (! preg_match('/^[0-9a-f-]{36}$/i', $orgId)) {
            throw new InvalidArgumentException('Organización inválida.');
        }
        $settings = new SettingsReader($this->org);
        $ctx = [
            'window' => max(0, $settings->int('dashboard.expiring_window_days', 30)),
            'followup_days' => max(0, $settings->int('sales.lead.followup_alert_days', 7)),
            'currency' => (string) $settings->get('dashboard.consolidation_currency', 'PEN'),
            'history' => max(0, $settings->int('dashboard.calculation.history_months', 3)),
        ];
        $specs = KpiSpecs::all();
        $defs = DB::table('kpi_definitions')->where('organization_id', $orgId)->where('is_active', true)
            ->whereIn('frequency', $frequencies)->when($codes, fn ($q) => $q->whereIn('code', $codes))
            ->orderBy('sort_order')->get(['id', 'code', 'unit', 'frequency']);

        $written = 0;
        foreach ($defs as $def) {
            $spec = $specs[$def->code] ?? null;
            if ($spec === null) {
                continue; // fase 3: fórmula aún sin traducir (por dimensión no soportada o insumo faltante)
            }
            foreach ($this->periods($def->frequency, $asOf, $ctx['history'], $withPreviousDay) as [$type, $start, $end]) {
                if (($spec['stock'] ?? false) && $end->lt($asOf->startOfDay())) {
                    continue; // un estado actual no se reconstruye hacia atrás
                }
                foreach ($this->rows($spec, $specs, $start, $end, $asOf, $ctx, $def->unit) as $row) {
                    $this->store((string) $def->id, $orgId, $type, $start, $end, $asOf, $def->unit, $row);
                    $written++;
                }
            }
        }

        return $written;
    }

    /** @return list<array{string, CarbonImmutable, CarbonImmutable}> */
    private function periods(string $frequency, CarbonImmutable $asOf, int $history, bool $withPreviousDay): array
    {
        if ($frequency !== 'monthly') {
            $out = [['day', $asOf->startOfDay(), $asOf->endOfDay()]];
            if ($withPreviousDay && $frequency === 'daily') {
                $prev = $asOf->subDay();
                $out[] = ['day', $prev->startOfDay(), $prev->endOfDay()];
            }

            return $out;
        }
        $out = [];
        for ($m = 0; $m <= $history; $m++) {
            $d = $asOf->startOfMonth()->subMonthsNoOverflow($m);
            $out[] = ['month', $d->startOfMonth(), $d->endOfMonth()];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, array<string, mixed>>  $specs
     * @param  array{window: int, followup_days: int, currency: string, history: int}  $ctx
     * @return list<array{currency: ?string, value: ?float, num: ?float, den: ?float, n: int, dim?: array<string, ?string>}>
     */
    private function rows(array $spec, array $specs, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $asOf, array $ctx, string $unit): array
    {
        if (isset($spec['derive'])) {
            $base = $this->rows($specs[$spec['derive']['code']], $specs, $start, $end, $asOf, $ctx, $unit);

            return array_map(fn (array $r): array => [...$r, 'value' => $r['value'] === null ? null : $r['value'] * $spec['derive']['factor'], 'num' => null, 'den' => null], $base);
        }

        if (isset($spec['compose'])) {
            return $this->composed($spec['compose'], $specs, $start, $end, $asOf, $ctx);
        }

        $orgId = $this->org->id();
        $cur = $spec['currency'] ?? null;
        $dim = $spec['dim'] ?? null; // [columna de kpi_snapshots => expresión]: brand_id | owner_user_id
        $dimCol = $dim !== null ? array_key_first($dim) : null;
        $now = $end->isFuture() ? CarbonImmutable::now() : $end;
        $ratio = isset($spec['num']);
        $select = ($cur ?? 'NULL::text').' AS cur, '
            .($ratio ? "({$spec['num']}) AS num, ({$spec['den']}) AS den" : "({$spec['value']}) AS v, NULL AS num, NULL AS den")
            .', COUNT(*) AS n'.($dim !== null ? ', ('.$dim[$dimCol].')::text AS dim' : '');
        $group = array_values(array_filter([$cur, $dim !== null ? $dim[$dimCol] : null]));
        $sql = "SELECT {$select} FROM {$spec['from']} WHERE t.organization_id = '{$orgId}' AND ({$spec['where']})"
            .($group !== [] ? ' GROUP BY '.implode(', ', $group) : '');
        $sql = $this->bind($sql, $start, $end, $now, $asOf, $ctx);
        if ($sql === null) {
            return []; // el insumo no está disponible (p. ej. sin calendario hábil): no se escribe nada
        }

        $out = [];
        foreach (DB::select($sql) as $r) {
            $num = $r->num !== null ? (float) $r->num : null;
            $den = $r->den !== null ? (float) $r->den : null;
            $value = $ratio ? (($den ?? 0.0) > 0.0 ? $num / $den * ($spec['mult'] ?? 1) : null) : ($r->v !== null ? (float) $r->v : null);
            $row = ['currency' => ($spec['consolidated'] ?? false) ? $ctx['currency'] : $r->cur, 'value' => $value, 'num' => $num, 'den' => $den, 'n' => (int) $r->n];
            if ($dim !== null) {
                $row['dim'] = [$dimCol => $r->dim];
            }
            $out[] = $row;
        }
        // Un indicador en dinero sin movimiento vale 0 en la moneda de consolidación, no "sin dato".
        if ($unit === 'money' && $out === [] && $dim === null) {
            $out[] = ['currency' => $ctx['currency'], 'value' => 0.0, 'num' => null, 'den' => null, 'n' => 0];
        }

        return $out;
    }


    /**
     * Indicadores que salen de otros ya calculados (COM-03, 07, 08, 09). Se recalculan sus insumos con el mismo
     * motor para el mismo periodo (no dependen del orden de la corrida ni de que el snapshot base exista).
     *
     * @param  array<string, array<string, mixed>>  $specs
     * @param  array{window: int, followup_days: int, currency: string, history: int}  $ctx
     * @return list<array{currency: ?string, value: ?float, num: ?float, den: ?float, n: int}>
     */
    private function composed(string $op, array $specs, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $asOf, array $ctx): array
    {
        $get = fn (string $code, CarbonImmutable $s, CarbonImmutable $e, string $unit): array => $this->rows($specs[$code], $specs, $s, $e, $asOf, $ctx, $unit);
        $first = static fn (array $rows): ?float => $rows[0]['value'] ?? null;
        $row = static fn (?string $cur, ?float $value, ?float $num = null, ?float $den = null): array => ['currency' => $cur, 'value' => $value, 'num' => $num, 'den' => $den, 'n' => 0];

        switch ($op) {
            case 'growth': // COM-03: variación del MRR frente al mes anterior
                $prevStart = $start->subMonthNoOverflow()->startOfMonth();
                $prev = [];
                foreach ($get('KPI-COM-01', $prevStart, $prevStart->endOfMonth(), 'money') as $r) {
                    $prev[$r['currency']] = $r['value'];
                }
                $out = [];
                foreach ($get('KPI-COM-01', $start, $end, 'money') as $r) {
                    $p = $prev[$r['currency']] ?? null;
                    $out[] = $row($r['currency'], $p !== null && $p > 0 ? ($r['value'] - $p) / $p * 100 : null, $r['value'], $p);
                }

                return $out;
            case 'churn': // COM-07: clientes perdidos del mes sobre clientes activos al inicio
                $lost = $first($get('KPI-COM-06', $start, $end, 'count')) ?? 0.0;
                $base = $first($get('KPI-COM-04', $start, $start, 'count')) ?? 0.0;

                return [$row(null, $base > 0 ? $lost / $base * 100 : null, $lost, $base)];
            case 'arpc': // COM-08: MRR / clientes activos
                $clients = $first($get('KPI-COM-04', $start, $end, 'count')) ?? 0.0;

                return array_map(fn (array $r): array => $row($r['currency'], $clients > 0 && $r['value'] !== null ? $r['value'] / $clients : null, $r['value'], $clients), $get('KPI-COM-01', $start, $end, 'money'));
            case 'ltv': // COM-09: ARPC * margen / abandono; sin valor si el abandono es 0
                $margin = $first($get('KPI-FIN-07', $start, $end, 'percent'));
                $churn = $first($this->composed('churn', $specs, $start, $end, $asOf, $ctx));
                $out = [];
                foreach ($this->composed('arpc', $specs, $start, $end, $asOf, $ctx) as $r) {
                    $ok = $r['value'] !== null && $margin !== null && $churn !== null && $churn > 0;
                    $out[] = $row($r['currency'], $ok ? $r['value'] * ($margin / 100) / ($churn / 100) : null);
                }

                return $out;
        }

        return [];
    }

    /** Fin de la ventana "próximos a vencer" del Libro: MAX(complaints.alert_days_before) días hábiles desde ahora. */
    private function complaintHorizon(CarbonImmutable $now): ?CarbonImmutable
    {
        $resolver = app(SettingsResolver::class);
        $scopes = [[]];
        foreach (DB::table('brands')->where('organization_id', $this->org->id())->pluck('id') as $brandId) {
            $scopes[] = ['brand' => (string) $brandId];
        }
        $max = 0;
        foreach ($scopes as $scope) {
            $raw = $resolver->get('complaints.alert_days_before', $scope);
            foreach (is_array($raw) ? $raw : [$raw] as $v) {
                $max = max($max, (int) $v);
            }
        }
        try {
            return app(BusinessCalendar::class)->addBusinessDays($now, $max)->endOfDay();
        } catch (RuntimeException) {
            return null; // sin horario hábil configurado no se inventa uno (M-CFG §4.7)
        }
    }

    /** @param array{window: int, followup_days: int, currency: string, history: int} $ctx */
    private function bind(string $sql, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now, CarbonImmutable $asOf, array $ctx): ?string
    {
        $habil = null;
        if (str_contains($sql, ':habil')) {
            $habil = $this->complaintHorizon($now);
            if ($habil === null) {
                return null;
            }
        }
        $map = [
            'inicio' => "'".$start->toIso8601String()."'::timestamptz",
            'fin' => "'".$end->toIso8601String()."'::timestamptz",
            'inicio_d' => "'".$start->toDateString()."'::date",
            'fin_d' => "'".$end->toDateString()."'::date",
            'ahora' => "'".$now->toIso8601String()."'::timestamptz",
            'hoy' => "'".$asOf->toDateString()."'::date",
            'window' => (string) $ctx['window'],
            'followup_days' => (string) $ctx['followup_days'],
            'moneda' => "'".preg_replace('/[^A-Z]/', '', strtoupper($ctx['currency']))."'",
            'org' => "'".$this->org->id()."'::uuid",
            'habil' => $habil !== null ? "'".$habil->toIso8601String()."'::timestamptz" : 'NULL',
        ];

        return (string) preg_replace_callback(
            '/(?<!:):(inicio_d|fin_d|inicio|fin|ahora|hoy|window|followup_days|moneda|org|habil)\b/',
            static fn (array $m): string => $map[$m[1]],
            $sql,
        );
    }

    /** @param array{currency: ?string, value: ?float, num: ?float, den: ?float, n: int, dim?: array<string, ?string>} $row */
    private function store(string $kpiId, string $orgId, string $type, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $asOf, string $unit, array $row): void
    {
        $money = $unit === 'money';
        $value = $row['value'];
        DB::statement(
            'INSERT INTO kpi_snapshots
                (organization_id, kpi_definition_id, period_type, period_start, period_end, currency, value, value_minor,
                 numerator, denominator, sample_count, is_partial, brand_id, owner_user_id, computed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, now())
             ON CONFLICT (organization_id, kpi_definition_id, period_type, period_start, brand_id, currency, product_category_id, owner_user_id)
             DO UPDATE SET period_end = EXCLUDED.period_end, value = EXCLUDED.value, value_minor = EXCLUDED.value_minor,
                numerator = EXCLUDED.numerator, denominator = EXCLUDED.denominator, sample_count = EXCLUDED.sample_count,
                is_partial = EXCLUDED.is_partial, computed_at = now(), version = kpi_snapshots.version + 1, updated_at = now()',
            [
                $orgId, $kpiId, $type, $start->toDateString(), $end->toDateString(), $row['currency'],
                $money || $value === null ? null : round($value, 4), $money && $value !== null ? (int) round($value) : null,
                $row['num'], $row['den'], $row['n'], $end->toDateString() >= $asOf->toDateString(),
                $row['dim']['brand_id'] ?? null, $row['dim']['owner_user_id'] ?? null,
            ],
        );
    }
}
