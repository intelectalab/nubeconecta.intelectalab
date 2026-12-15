<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;

/**
 * Tipo de cambio vigente para la web comercial (M-TEN, F1), que muestra en soles
 * los planes en dólares. Sin token: límite por IP. El valor lo mantiene el
 * operador en el ajuste `tenancy.public.usd_pen_rate` (no es un feed en vivo).
 */
final class PublicExchangeRateController
{
    public function __construct(
        private readonly SettingsReader $settings,
        private readonly CurrentOrganization $current,
    ) {}

    public function latest(): JsonResponse
    {
        // Las rutas abiertas no fijan organización: se usa la operadora.
        $operatorId = Organization::query()->operators()->orderBy('created_at')->value('id');
        if ($operatorId !== null) {
            $this->current->set($operatorId);
        }

        $rate = (float) $this->settings->get('tenancy.public.usd_pen_rate', 3.75);

        return response()->json([
            'data' => [
                'base' => 'USD',
                'quote' => 'PEN',
                'rate' => $rate,
                'as_of' => now()->toDateString(),
            ],
        ])->header('Cache-Control', 'public, max-age=3600');
    }
}
