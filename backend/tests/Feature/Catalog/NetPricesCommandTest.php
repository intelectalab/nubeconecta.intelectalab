<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Catálogo cargado con IGV incluido y sin tasa: se corrige sin cambiar el precio al público. */
final class NetPricesCommandTest extends SalesFlowTestCase
{
    public function test_simulates_then_converts_once_and_keeps_the_public_price(): void
    {
        DB::table('tax_rates')->delete();
        DB::table('plan_prices')->update(['price_minor' => 10500, 'promo_price_minor' => null]);
        $prices = fn (): array => DB::table('plan_prices')->pluck('price_minor')->unique()->values()->all();

        $this->artisan('hub:catalog:net-prices', ['--brand' => 'marca-a'])->expectsOutputToContain('Simulación')->assertSuccessful();
        $this->assertSame([[10500], 0], [$prices(), DB::table('tax_rates')->count()]);

        $this->artisan('hub:catalog:net-prices', ['--brand' => 'marca-a', '--apply' => true])->assertSuccessful();
        $this->assertSame([8898], $prices());
        $this->assertSame(10500, (int) round(8898 * 1.18));
        $this->assertSame('18.0000', DB::table('tax_rates')->where('code', 'igv')->value('rate_percent'));
        $this->assertTrue(DB::table('audit_events')->where('action', 'plan_price.net_converted')->exists());

        // Repetirlo no descuenta el IGV otra vez.
        $this->artisan('hub:catalog:net-prices', ['--brand' => 'marca-a', '--apply' => true])->assertFailed();
        $this->assertSame([8898], $prices());
    }

    public function test_unknown_brand_changes_nothing(): void
    {
        $before = DB::table('plan_prices')->sum('price_minor');
        $this->artisan('hub:catalog:net-prices', ['--brand' => 'no-existe', '--apply' => true])->assertExitCode(2);
        $this->assertSame($before, DB::table('plan_prices')->sum('price_minor'));
    }
}
