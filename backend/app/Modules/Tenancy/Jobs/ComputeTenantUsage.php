<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Events\TenantUsageWarning;
use App\Shared\Organization\PlanLimits;
use App\Shared\Organization\Platform;
use App\Shared\Settings\SettingsReader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * RN-TEN-011: mide cada día, por inquilino operativo, clientes activos, marcas y
 * usuarios del personal contra el plan más los complementos y guarda la instantánea en
 * `tenant_usage_snapshots` (una por cuenta y día; correrlo dos veces el mismo día
 * actualiza la misma fila). Avisa (evento TenantUsageWarning) al cruzar
 * `tenancy.usage.warning_percent`, una sola vez por cruce.
 *
 * No es una transición de estado: no usa TransitionTenantAccount. Nunca borra ni
 * bloquea datos; el bloqueo de altas lo aplica PlanLimits tras la gracia.
 */
final class ComputeTenantUsage implements ShouldQueue
{
    use Dispatchable, Queueable;

    /** Estados en los que el inquilino opera y se mide (no `suspended`, `cancelled` ni `closed`). */
    private const OPERATIONAL = ['trial', 'active', 'past_due'];

    /** snapshot → métrica de PlanLimits */
    private const METRIC_COLUMN = ['customers' => 'active_customers', 'brands' => 'brands', 'staff_users' => 'staff_users'];

    /** @return int instantáneas escritas */
    public function handle(PlanLimits $limits, SettingsReader $settings): int
    {
        $warnAt = max(1, $settings->int('tenancy.usage.warning_percent', 90));
        $today = now()->toDateString();

        return Platform::crossOrg(function () use ($limits, $warnAt, $today): int {
            $done = 0;
            $accounts = DB::table('tenant_accounts')
                ->whereIn('status', self::OPERATIONAL)->whereNotNull('tenant_organization_id')
                ->orderBy('id')
                ->get(['id', 'organization_id', 'tenant_organization_id']);

            foreach ($accounts as $a) {
                $orgId = (string) $a->tenant_organization_id;
                $usage = $limits->usage($orgId);
                $caps = $limits->limits($orgId);

                $over = false;
                $warnings = [];
                foreach (array_keys(self::METRIC_COLUMN) as $metric) {
                    $cap = $caps[$metric];
                    if ($cap === null) {
                        continue;   // NULL = ilimitado: nunca excede ni avisa
                    }
                    $over = $over || $usage[$metric] > $cap;
                    $percent = $cap > 0 ? intdiv($usage[$metric] * 100, $cap) : 100;
                    if ($percent >= $warnAt) {
                        $warnings[$metric] = [$usage[$metric], $cap, $percent];
                    }
                }

                // Consumo anterior (instantánea previa más reciente) para detectar el cruce.
                $prev = DB::table('tenant_usage_snapshots')->where('tenant_account_id', $a->id)
                    ->where('snapshot_date', '<', $today)->orderByDesc('snapshot_date')->first();
                $isNew = ! DB::table('tenant_usage_snapshots')->where('tenant_account_id', $a->id)->where('snapshot_date', $today)->exists();

                DB::table('tenant_usage_snapshots')->upsert([[
                    'id' => (string) Str::uuid(),
                    'organization_id' => $a->organization_id,
                    'tenant_account_id' => $a->id,
                    'snapshot_date' => $today,
                    'active_customers' => $usage['customers'],
                    'brands' => $usage['brands'],
                    'staff_users' => $usage['staff_users'],
                    // Sin fuente de almacenamiento por organización hoy (los archivos no se
                    // totalizan por inquilino): 0 hasta que Files exponga el total (RN-TEN-011).
                    'storage_mb' => 0,
                    'over_limit' => $over,
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['organization_id', 'tenant_account_id', 'snapshot_date'], ['active_customers', 'brands', 'staff_users', 'storage_mb', 'over_limit', 'updated_at']);
                $done++;

                // Aviso solo la primera corrida del día y solo al CRUZAR el umbral (no a diario).
                if (! $isNew) {
                    continue;
                }
                foreach ($warnings as $metric => [$used, $cap, $percent]) {
                    $prevUsed = $prev === null ? null : (int) $prev->{self::METRIC_COLUMN[$metric]};
                    $prevPercent = $prevUsed === null || $cap <= 0 ? -1 : intdiv($prevUsed * 100, $cap);
                    $wasOver = $prevUsed !== null && $prevUsed > $cap;
                    $nowOver = $used > $cap;
                    if ($prevPercent < $warnAt || ($nowOver && ! $wasOver)) {
                        TenantUsageWarning::dispatch((string) $a->id, $orgId, $metric, $used, $cap, $percent, $nowOver);
                    }
                }
            }

            return $done;
        });
    }
}
