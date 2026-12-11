<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Models\Plan;
use App\Modules\Catalog\Models\PlanPrice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Models\SaasPlan;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de facturación de la suscripción SaaS (M-TEN, Fase 2 — D-37
 * "auto-sembrar desde saas_plans"). En la organización operadora crea UN
 * producto (code = ajuste `tenancy.billing.operator_product_code`, por defecto
 * NUBE-SAAS) y, por cada `saas_plan` activo × ciclo {mensual, anual}, un plan de
 * catálogo con su precio: así la suscripción del inquilino se cobra reutilizando
 * todo el flujo de Billing (pedido → servicio → factura → Mercado Pago).
 *
 * El precio anual = mensual × (12 − meses gratis del plan). Idempotente (por
 * `code`). Fuera de DatabaseSeeder: se corre a mano en dev
 * (`php artisan db:seed --class=Database\\Seeders\\TenancyBillingSeeder`).
 */
final class TenancyBillingSeeder extends Seeder
{
    public function run(): void
    {
        $operator = Organization::query()->where('is_operator', true)->orderBy('created_at')->first()
            ?? Organization::ensureDefault();
        app(CurrentOrganization::class)->set($operator->id);

        $productCode = (string) app(SettingsReader::class)->get('tenancy.billing.operator_product_code', 'NUBE-SAAS');

        $category = DB::table('product_categories')->where('organization_id', $operator->id)->where('code', 'saas-plataforma')->value('id');
        if ($category === null) {
            $category = (string) \Illuminate\Support\Str::uuid7();
            DB::table('product_categories')->insert([
                'id' => $category, 'organization_id' => $operator->id, 'code' => 'saas-plataforma',
                'name' => 'Plataforma SaaS', 'kind' => 'custom', 'is_system' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $product = Product::query()->updateOrCreate(
            ['code' => $productCode],
            [
                'category_id' => $category, 'name' => 'Suscripción NubeConecta',
                'description' => 'Suscripción a la plataforma NubeConecta (uso del sistema por el inquilino).',
                'billing_type' => 'recurring', 'provisioning_rule' => 'manual',
                'requires_contract' => false, 'export_eligible' => false,
                'is_active' => true, 'sellable_online' => false,
            ],
        );

        $plans = SaasPlan::query()->where('status', 'active')->orderBy('sort_order')->orderBy('code')->get();
        foreach ($plans as $saasPlan) {
            $freeMonths = max(0, min(11, (int) $saasPlan->annual_free_months));
            $this->catalogPlan($product->id, $saasPlan, 'monthly', 'M', $saasPlan->price_minor);
            $this->catalogPlan($product->id, $saasPlan, 'annual', 'A', $saasPlan->price_minor * (12 - $freeMonths));
        }
    }

    /** Un plan de catálogo (ciclo) para un saas_plan, con su precio vigente desde hoy. */
    private function catalogPlan(string $productId, SaasPlan $saasPlan, string $cycle, string $suffix, int $priceMinor): void
    {
        $label = $cycle === 'annual' ? 'Anual' : 'Mensual';
        $plan = Plan::query()->updateOrCreate(
            ['code' => "SAAS-{$saasPlan->code}-{$suffix}"],
            ['product_id' => $productId, 'name' => "{$saasPlan->name} · {$label}", 'cycle' => $cycle, 'is_active' => true],
        );

        $existing = PlanPrice::query()->where('plan_id', $plan->id)->where('currency', $saasPlan->currency)->whereNull('effective_to')->first();
        if ($existing !== null) {
            if ((int) $existing->price_minor !== $priceMinor) {
                $existing->forceFill(['price_minor' => $priceMinor])->save();
            }

            return;
        }
        PlanPrice::query()->create([
            'plan_id' => $plan->id, 'currency' => $saasPlan->currency, 'price_minor' => $priceMinor,
            'setup_fee_minor' => 0, 'effective_from' => now()->toDateString(),
        ]);
    }
}
