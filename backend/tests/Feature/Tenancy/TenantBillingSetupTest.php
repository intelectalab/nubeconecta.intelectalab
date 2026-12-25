<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Modules\Tenancy\Services\TenantProvisioner;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\SalesFlowTestCase;

/** Una empresa nueva puede cobrar y emitir: nace con medios de pago y con la tasa de IGV de la operadora. */
final class TenantBillingSetupTest extends SalesFlowTestCase
{
    public function test_new_tenant_has_payment_methods_and_tax_rate_and_the_command_repairs_old_ones(): void
    {
        $operator = (string) DB::table('organizations')->value('id');
        app(CurrentOrganization::class)->set($operator);
        if (! DB::table('tax_rates')->where('organization_id', $operator)->exists()) {
            DB::table('tax_rates')->insert(['id' => Str::uuid(), 'organization_id' => $operator, 'code' => 'igv', 'name' => 'IGV', 'country' => 'PE', 'rate_percent' => '18', 'effective_from' => '2011-03-01']);
        }
        $before = DB::table('payment_methods')->where('organization_id', $operator)->count();
        $tenant = (string) app(TenantProvisioner::class)->create(['name' => 'Hosting Demo', 'slug' => 'hosting-demo', 'admin_name' => 'Ana', 'admin_email' => 'ana@hosting-demo.test'])['organization']->id;
        $codes = fn (): array => DB::table('payment_methods')->where('organization_id', $tenant)->orderBy('code')->pluck('code')->all();

        $this->assertSame(['bank_transfer', 'card_gateway'], $codes());
        $this->assertSame('18.0000', DB::table('tax_rates')->where('organization_id', $tenant)->value('rate_percent'));

        DB::table('payment_methods')->where('organization_id', $tenant)->delete();
        $this->artisan('hub:billing:payment-methods', ['--brand' => 'hosting-demo'])->assertSuccessful();
        $this->artisan('hub:billing:payment-methods', ['--brand' => 'hosting-demo'])->assertSuccessful();
        $this->assertSame(['bank_transfer', 'card_gateway'], $codes());
        $this->assertSame($before, DB::table('payment_methods')->where('organization_id', $operator)->count());
    }
}
