<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Models\HostingPackageSpec;
use App\Modules\Catalog\Models\Plan;
use App\Modules\Catalog\Models\PlanPrice;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Identity\Models\Organization;
use App\Modules\Inventory\Models\HostingNode;
use App\Modules\Inventory\Models\Resource;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Seeder;

/**
 * Catálogo de hosting sobre WHM: nodo priva95 + 12 planes en BORRADOR
 * (is_active=false, sellable_online=false, precio 0 como marcador).
 * Idempotente (nodo por hostname, producto por code HOST-*, ficha por whm_package).
 * Fuera de DatabaseSeeder: `php artisan db:seed --class=Database\\Seeders\\HostingCatalogSeeder --force`.
 */
final class HostingCatalogSeeder extends Seeder
{
    private const HOSTNAME = 'priva95.privatednsorg.com';

    /** [code, nombre, disk_mb, whm_package exacto] */
    private const PLANS = [
        ['HOST-512MB', 'Hosting 512 MB', 512, 'servercre1_Paquete 512 mb'],
        ['HOST-1GB', 'Hosting 1 GB', 1024, 'servercre1_1 GB'],
        ['HOST-2GB', 'Hosting 2 GB', 2048, 'servercre1_2gb'],
        ['HOST-3GB', 'Hosting 3 GB', 3072, 'servercre1_3 GB'],
        ['HOST-5GB', 'Hosting 5 GB', 5120, 'servercre1_5 GB'],
        ['HOST-6GB', 'Hosting 6 GB', 6144, 'servercre1_Hosting 6GB'],
        ['HOST-9GB', 'Hosting 9 GB', 9216, 'servercre1_9 GB'],
        ['HOST-10GB', 'Hosting 10 GB', 10240, 'servercre1_10 GB'],
        ['HOST-15GB', 'Hosting 15 GB', 15360, 'servercre1_15 GB'],
        ['HOST-20GB', 'Hosting 20 GB', 20480, 'servercre1_Plan 20 gb'],
        ['HOST-MD-5GB', 'Hosting Multidominio 5 GB', 5120, 'servercre1_Mutidominio 5gb'],
        ['HOST-MD-10GB', 'Hosting Multidominio 10 GB', 10240, 'servercre1_paquete 10GB multidominios'],
    ];

    public function run(): void
    {
        $operator = Organization::query()->where('is_operator', true)->orderBy('created_at')->first()
            ?? Organization::query()->orderBy('created_at')->firstOrFail();
        app(CurrentOrganization::class)->set($operator->id);

        $node = HostingNode::query()->where('hostname', self::HOSTNAME)->first();
        if ($node === null) {
            $resource = Resource::query()->create(['type' => 'hosting_node', 'name' => self::HOSTNAME]);
            $node = new HostingNode;
            $node->forceFill([
                'resource_id' => $resource->id, 'kind' => 'reseller', 'panel' => 'whm', 'hostname' => self::HOSTNAME,
                'status' => 'active', 'accepts_new_accounts' => true, 'accounts_limit' => null, 'accounts_used' => 0,
            ])->save();
        }

        $category = ProductCategory::query()->where('kind', 'shared_hosting')->first()
            ?? ProductCategory::query()->where('code', 'hosting')->first()
            ?? ProductCategory::query()->create(['code' => 'hosting', 'name' => 'Hosting', 'kind' => 'shared_hosting']);

        foreach (self::PLANS as [$code, $name, $diskMb, $whmPackage]) {
            if (HostingPackageSpec::query()->where('whm_package', $whmPackage)->exists()) {
                continue;
            }

            $product = Product::query()->where('code', $code)->first() ?? Product::query()->create([
                'code' => $code, 'category_id' => $category->id, 'name' => $name, 'billing_type' => 'recurring',
                'provisioning_rule' => 'manual', 'is_active' => false, 'sellable_online' => false,
            ]);

            $plan = Plan::query()->where('product_id', $product->id)->first() ?? Plan::query()->create([
                'product_id' => $product->id, 'code' => $code.'-M', 'name' => 'Mensual', 'cycle' => 'monthly',
            ]);
            if (! PlanPrice::query()->where('plan_id', $plan->id)->exists()) {
                PlanPrice::query()->create([
                    'plan_id' => $plan->id, 'currency' => 'PEN', 'price_minor' => 0, 'effective_from' => now()->toDateString(),
                ]);
            }

            HostingPackageSpec::query()->create([
                'product_id' => $product->id, 'whm_package' => $whmPackage, 'disk_mb' => $diskMb, 'preferred_node_id' => $node->id,
            ]);
        }
    }
}
