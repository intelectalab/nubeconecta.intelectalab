<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Metas de indicadores (docs/14, tabla kpi_targets) y etiqueta de dominios en los vencimientos de Inicio. */
final class KpiTargetTest extends SalesFlowTestCase
{
    private const URL = '/api/v1/admin/kpi-targets';

    public function test_money_and_count_targets_are_saved_listed_updated_and_deleted(): void
    {
        $month = now()->startOfMonth()->toDateString();
        $money = $this->postJson(self::URL, ['kpi_code' => 'KPI-FIN-01', 'period_type' => 'month', 'period_start' => $month, 'target' => ['amount_minor' => 6200000, 'currency' => 'PEN']])->assertCreated()->json('data');
        $this->assertSame(['KPI-FIN-01', ['amount_minor' => 6200000, 'currency' => 'PEN'], null], [$money['kpi_code'], $money['target'], $money['target_value']]);
        $this->postJson(self::URL, ['kpi_code' => 'KPI-SOP-01', 'period_type' => 'month', 'period_start' => $month, 'target_value' => 40])->assertCreated();

        $this->getJson(self::URL.'?filter[period_type]=month&filter[period_start]='.$month)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(self::URL.'?filter[period_start]=2020-01-01')->assertOk()->assertJsonCount(0, 'data');

        $this->patchJson(self::URL.'/'.$money['id'], ['version' => $money['version'], 'target' => ['amount_minor' => 100, 'currency' => 'PEN']])->assertOk()->assertJsonPath('data.target.amount_minor', 100);
        $this->patchJson(self::URL.'/'.$money['id'], ['version' => $money['version'], 'target' => ['amount_minor' => 200, 'currency' => 'PEN']])->assertStatus(409);
        $this->deleteJson(self::URL.'/'.$money['id'])->assertNoContent();
        $this->assertSame(1, DB::table('kpi_targets')->count());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'kpi_target.deleted')->count());
    }

    public function test_rejects_wrong_unit_period_duplicate_unknown_kpi_and_missing_permission(): void
    {
        $month = ['period_type' => 'month', 'period_start' => now()->startOfMonth()->toDateString()];
        $this->assertProblem($this->postJson(self::URL, $month + ['kpi_code' => 'KPI-FIN-01', 'target_value' => 5]), 422, 'validation_failed');
        $this->assertProblem($this->postJson(self::URL, $month + ['kpi_code' => 'KPI-SOP-04', 'target_value' => 101]), 422, 'validation_failed');
        $this->assertProblem($this->postJson(self::URL, $month + ['kpi_code' => 'NO-EXISTE', 'target_value' => 5]), 422, 'validation_failed');
        $this->assertProblem($this->postJson(self::URL, ['period_type' => 'month', 'period_start' => now()->startOfMonth()->addDay()->toDateString(), 'kpi_code' => 'KPI-SOP-01', 'target_value' => 5]), 422, 'validation_failed');
        $this->postJson(self::URL, $month + ['kpi_code' => 'KPI-SOP-01', 'target_value' => 5])->assertCreated();
        $this->assertProblem($this->postJson(self::URL, $month + ['kpi_code' => 'KPI-SOP-01', 'target_value' => 6]), 409, 'conflict');

        $this->actAs($this->makeUser(['support'], mfa: true));
        $this->postJson(self::URL, $month + ['kpi_code' => 'KPI-SOP-02', 'target_value' => 5])->assertForbidden();
    }

    public function test_domain_renewal_shows_its_name_once(): void
    {
        DB::table('domains')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'organization_id' => DB::table('organizations')->value('id'), 'name' => 'mitienda.com', 'tld' => 'com', 'customer_id' => $this->rucCustomer, 'holder' => 'customer', 'status' => 'active', 'registry_expires_at' => now()->addDays(5)]);
        $labels = array_column($this->getJson('/api/v1/admin/dashboard/renewals')->assertOk()->json('data'), 'label');
        $this->assertContains('mitienda.com', $labels);
        $this->assertNotContains('mitienda.com.com', $labels);
    }
}
