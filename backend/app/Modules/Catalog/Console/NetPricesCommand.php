<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Console;

use App\Modules\Brands\Models\Brand;
use App\Modules\Catalog\Events\PlanPriceChanged;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Corrige un catálogo cargado con precios al público (IGV incluido) en una organización sin tasa de IGV:
 * deja los precios netos, como los espera el sistema, y registra la tasa. El precio final no cambia.
 * Sin --apply solo muestra lo que haría. No corre dos veces: si ya hay una tasa vigente, se detiene.
 */
final class NetPricesCommand extends Command
{
    protected $signature = 'hub:catalog:net-prices
        {--brand= : Código de la marca}
        {--rate=18 : Tasa de IGV incluida hoy en los precios, en porcentaje}
        {--domains : Corregir también los precios de dominios}
        {--apply : Guardar los cambios; sin esto solo simula}';

    protected $description = 'Convierte a netos los precios cargados con IGV incluido y registra la tasa de IGV';

    public function handle(CurrentOrganization $current, AuditLogger $audit): int
    {
        $rate = (string) $this->option('rate');
        if (preg_match('/^\d{1,2}(\.\d{1,4})?$/', $rate) !== 1 || (float) $rate <= 0) {
            $this->error('Escriba la tasa en porcentaje, por ejemplo --rate=18.');

            return self::INVALID;
        }
        $all = Platform::crossOrg(static fn () => Brand::query()->withoutGlobalScope('organization')->orderBy('name')->get(['id', 'code', 'name', 'organization_id']));
        $brands = $all->where('code', (string) $this->option('brand'));
        if ($brands->count() !== 1) {
            $this->error($brands->isEmpty() ? 'No existe esa marca. Marcas disponibles:' : 'Hay varias marcas con ese código. No se cambió nada.');
            $this->table(['Código', 'Nombre', 'Organización'], $all->map(fn (Brand $b) => [$b->code, $b->name, $b->organization_id])->all());

            return self::INVALID;
        }
        $brand = $brands->first();
        $org = (string) $brand->organization_id;
        $current->set($org);

        return DB::transaction(function () use ($org, $brand, $rate, $audit): int {
            // El bloqueo evita que dos ejecuciones a la vez descuenten el IGV dos veces.
            DB::table('organizations')->where('id', $org)->lockForUpdate()->first(['id']);
            if (DB::table('tax_rates')->where('organization_id', $org)->where('code', 'igv')->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', now()->toDateString()))->exists()) {
                $this->error('Esta organización ya tiene una tasa de IGV: sus precios se consideran netos. No se cambió nada.');

                return self::FAILURE;
            }
            $factor = 1 + ((float) $rate) / 100;
            $net = static fn (?int $gross): ?int => $gross === null ? null : (int) round($gross / $factor);
            $money = static fn (?int $minor): string => $minor === null ? '—' : number_format($minor / 100, 2);
            $apply = (bool) $this->option('apply');
            $rows = [];
            $drift = 0;

            $prices = DB::table('plan_prices as pp')->join('plans as pl', 'pl.id', '=', 'pp.plan_id')->where('pp.organization_id', $org)
                ->where(fn ($q) => $q->whereNull('pp.effective_to')->orWhere('pp.effective_to', '>', now()->toDateString()))
                ->orderBy('pl.code')->orderBy('pp.currency')->get(['pp.id', 'pp.plan_id', 'pp.currency', 'pp.price_minor', 'pp.promo_price_minor', 'pp.setup_fee_minor', 'pl.code']);
            foreach ($prices as $p) {
                $before = ['price_minor' => (int) $p->price_minor, 'promo_price_minor' => $p->promo_price_minor === null ? null : (int) $p->promo_price_minor, 'setup_fee_minor' => (int) $p->setup_fee_minor];
                $after = array_map($net, $before);
                $public = (int) round($after['price_minor'] * $factor);
                $drift += $public === $before['price_minor'] ? 0 : 1;
                $rows[] = [$p->code, trim((string) $p->currency), $money($before['price_minor']), $money($after['price_minor']), $money($public)];
                if ($apply) {
                    DB::table('plan_prices')->where('id', $p->id)->update($after + ['version' => DB::raw('version + 1'), 'updated_at' => now()]);
                    $audit->record('plan_price.net_converted', 'plan_price', (string) $p->id, $before, $after, ['rate_percent' => $rate]);
                    PlanPriceChanged::dispatch($org, (string) $p->plan_id, (string) $p->id, 'updated');
                }
            }

            $domains = DB::table('domain_tld_prices')->where('organization_id', $org)->whereNotNull('price_minor')
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', now()->toDateString()))->orderBy('tld')->orderBy('operation')->get(['id', 'tld', 'operation', 'currency', 'price_minor']);
            if ($this->option('domains')) {
                foreach ($domains as $d) {
                    $after = $net((int) $d->price_minor);
                    $public = (int) round($after * $factor);
                    $drift += $public === (int) $d->price_minor ? 0 : 1;
                    $rows[] = ["dominio .{$d->tld} {$d->operation}", trim((string) $d->currency), $money((int) $d->price_minor), $money($after), $money($public)];
                    if ($apply) {
                        DB::table('domain_tld_prices')->where('id', $d->id)->update(['price_minor' => $after, 'updated_at' => now()]);
                        $audit->record('domain_tld_price.net_converted', 'domain_tld_price', (string) $d->id, ['price_minor' => (int) $d->price_minor], ['price_minor' => $after], ['rate_percent' => $rate]);
                    }
                }
            }

            $this->table(['Plan', 'Moneda', 'Hoy', 'Nuevo sin IGV', 'Al público con IGV'], $rows);
            if ($drift > 0) {
                $this->warn("{$drift} precio(s) cambian un céntimo por redondeo.");
            }
            if (! $this->option('domains') && $domains->isNotEmpty()) {
                $this->warn("Hay {$domains->count()} precio(s) de dominios sin tocar. Si también incluyen IGV, agregue --domains.");
            }
            $services = DB::table('subscriptions')->where('organization_id', $org)->where('status', 'active')->count();
            if ($services > 0) {
                $this->warn("Hay {$services} suscripción(es) activas: conservan su precio y desde ahora se les sumará el IGV. Revíselas.");
            }
            if (! $apply) {
                $this->info('Simulación: no se cambió nada. Para guardar, repita con --apply.');

                return self::SUCCESS;
            }
            $id = (string) Str::uuid7();
            $tax = ['code' => 'igv', 'name' => 'IGV', 'country' => 'PE', 'rate_percent' => $rate, 'effective_from' => now()->toDateString()];
            DB::table('tax_rates')->insert(['id' => $id, 'organization_id' => $org] + $tax);
            $audit->record('tax_rate.created', 'tax_rate', $id, null, $tax);
            $this->info("Listo: {$brand->name} tiene ".count($rows)." precio(s) sin IGV y la tasa de {$rate} %.");

            return self::SUCCESS;
        });
    }
}
