<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\Organization;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Database\Seeder;

/**
 * Deja listo el servicio externo "Mercado Pago" (tipo pago) con su cuenta y el
 * conector `mercadopago`, para que aparezca en "Servicios externos" y el operador
 * cargue allí el token real (que pasa a la Bóveda). Idempotente; no toca
 * credenciales ni el modo sandbox (eso sigue en el .env hasta que se cargue en la
 * Bóveda). Pertenece a la organización operadora.
 */
final class MercadoPagoProviderSeeder extends Seeder
{
    public function run(): void
    {
        $operator = Organization::query()->operators()->orderBy('created_at')->first();
        if ($operator === null) {
            return;
        }

        $provider = Provider::withoutGlobalScope('organization')->firstOrCreate(
            ['organization_id' => $operator->id, 'code' => 'mercadopago'],
            ['name' => 'Mercado Pago', 'type' => 'payment', 'connector' => 'mercadopago', 'origin' => 'company', 'status' => 'active'],
        );

        ProviderAccount::withoutGlobalScope('organization')->firstOrCreate(
            ['organization_id' => $operator->id, 'provider_id' => $provider->id, 'label' => 'Mercado Pago'],
            ['connector' => 'mercadopago', 'connector_enabled' => true, 'owner' => 'company', 'status' => 'active'],
        );
    }
}
