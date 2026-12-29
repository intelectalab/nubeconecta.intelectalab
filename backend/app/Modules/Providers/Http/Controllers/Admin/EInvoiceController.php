<?php

declare(strict_types=1);

namespace App\Modules\Providers\Http\Controllers\Admin;

use App\Modules\Providers\Services\EInvoiceOnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Conexión guiada de facturación electrónica (historia 556): Nubefact recomendado, con
 * SUNAT propio o SaaS propio como alternativa. Un solo paso. Reusa providers.provider_account.*.
 */
final class EInvoiceController extends Controller
{
    public function __construct(private readonly EInvoiceOnboardingService $onboarding) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'data' => $this->onboarding->status(),
            'meta' => ['connectors' => EInvoiceOnboardingService::CONNECTORS, 'fields' => $this->onboarding->fields()],
        ]);
    }

    public function connect(Request $request): JsonResponse
    {
        $data = $request->validate([
            'connector' => ['required', 'string', 'in:'.implode(',', EInvoiceOnboardingService::CONNECTORS)],
            'credentials' => ['required', 'array'],
            'credentials.*' => ['string', 'max:1000'],
        ]);

        return response()->json(['data' => $this->onboarding->connect($data['connector'], $data['credentials'])]);
    }
}
