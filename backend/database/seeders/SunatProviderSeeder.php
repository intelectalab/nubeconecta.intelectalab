<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\Organization;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Database\Seeder;

/**
 * Deja listo el servicio externo "SUNAT · Facturación electrónica" (tipo einvoice)
 * con su cuenta y el conector `sunat`, para que el operador guarde en la Bóveda las
 * credenciales SOL (RUC, usuario, clave), listas para cuando se construya la emisión
 * real (D-01, OSE/PSE por elegir). Idempotente. NO activa emisión: la facturación
 * electrónica sigue simulada hasta la integración real. Organización operadora.
 */
final class SunatProviderSeeder extends Seeder
{
    public function run(): void
    {
        $operator = Organization::query()->operators()->orderBy('created_at')->first();
        if ($operator === null) {
            return;
        }

        $provider = Provider::withoutGlobalScope('organization')->firstOrCreate(
            ['organization_id' => $operator->id, 'code' => 'sunat'],
            ['name' => 'SUNAT · Facturación electrónica', 'type' => 'einvoice', 'connector' => 'sunat', 'origin' => 'company', 'status' => 'active'],
        );

        ProviderAccount::withoutGlobalScope('organization')->firstOrCreate(
            ['organization_id' => $operator->id, 'provider_id' => $provider->id, 'label' => 'SUNAT (SOL)'],
            ['connector' => 'sunat', 'connector_enabled' => true, 'owner' => 'company', 'status' => 'active'],
        );
    }
}
