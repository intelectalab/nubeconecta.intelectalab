<?php

declare(strict_types=1);

namespace App\Modules\Providers\Http\Controllers\Admin;

use App\Modules\Providers\Services\CardGatewayOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Conexión guiada de Mercado Pago para el inquilino (historia 554). Un solo paso:
 * pegar el token de acceso y la clave de webhook. El servicio arma la cuenta, guarda
 * las credenciales en la Bóveda, prueba y habilita. Reusa permisos providers.provider_account.*.
 */
final class CardGatewayController extends Controller
{
    public function __construct(private readonly CardGatewayOnboardingService $onboarding) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->onboarding->status()]);
    }

    public function connect(Request $request): JsonResponse
    {
        $data = $request->validate([
            'access_token' => ['required', 'string', 'max:1000'],
            'webhook_secret' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json(['data' => $this->onboarding->connect($data['access_token'], $data['webhook_secret'])]);
    }
}
