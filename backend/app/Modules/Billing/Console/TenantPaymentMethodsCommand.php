<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Database\Seeders\BillingSeeder;
use App\Modules\Brands\Models\Brand;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Organization\Platform;
use Illuminate\Console\Command;

/** Crea transferencia y tarjeta en una empresa dada de alta sin medios de pago. Repetirlo no cambia nada. */
final class TenantPaymentMethodsCommand extends Command
{
    protected $signature = 'hub:billing:payment-methods {--brand= : Código de la marca}';

    protected $description = 'Crea los medios de pago que le falten a una empresa';

    public function handle(CurrentOrganization $current, BillingSeeder $seeder, AuditLogger $audit): int
    {
        $brands = Platform::crossOrg(fn () => Brand::query()->withoutGlobalScope('organization')->where('code', (string) $this->option('brand'))->get(['id', 'name', 'organization_id']));
        if ($brands->count() !== 1) {
            $this->error($brands->isEmpty() ? 'No existe esa marca.' : 'Hay varias marcas con ese código.');

            return self::INVALID;
        }
        $org = (string) $brands->first()->organization_id;
        $current->set($org);
        $created = $seeder->seed(BillingSeeder::TENANT);
        if ($created > 0) {
            $audit->record('payment_method.defaults_created', 'organization', $org, null, ['created' => $created]);
        }
        $this->info("{$brands->first()->name}: {$created} medio(s) de pago creado(s). La tarjeta funciona cuando la empresa conecte su propio Mercado Pago.");

        return self::SUCCESS;
    }
}
