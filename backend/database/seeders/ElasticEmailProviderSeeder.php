<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\Organization;
use App\Modules\Providers\Models\Provider;
use App\Modules\Providers\Models\ProviderAccount;
use Illuminate\Database\Seeder;

/**
 * Deja listo el servicio externo "Elastic Email" (tipo correo) con su cuenta y el
 * conector `elastic_email`, para que aparezca en "Servicios externos" y el operador
 * cargue allí el usuario/clave SMTP real (que pasan a la Bóveda). Idempotente; no
 * toca credenciales ni host/puerto (eso sigue en el .env hasta que se cargue en la
 * Bóveda). Pertenece a la organización operadora.
 */
final class ElasticEmailProviderSeeder extends Seeder
{
    public function run(): void
    {
        $operator = Organization::query()->operators()->orderBy('created_at')->first();
        if ($operator === null) {
            return;
        }

        $provider = Provider::withoutGlobalScope('organization')->firstOrCreate(
            ['organization_id' => $operator->id, 'code' => 'elastic-email'],
            ['name' => 'Elastic Email', 'type' => 'email', 'connector' => 'elastic_email', 'origin' => 'company', 'status' => 'active'],
        );

        ProviderAccount::withoutGlobalScope('organization')->firstOrCreate(
            ['organization_id' => $operator->id, 'provider_id' => $provider->id, 'label' => 'Elastic Email'],
            ['connector' => 'elastic_email', 'connector_enabled' => true, 'owner' => 'company', 'status' => 'active'],
        );
    }
}
