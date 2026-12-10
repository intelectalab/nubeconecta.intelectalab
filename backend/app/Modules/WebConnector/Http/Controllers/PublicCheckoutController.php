<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Customers\Support\TaxIdValidator;
use App\Modules\WebConnector\Models\WpSite;
use App\Modules\WebConnector\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Checkout de autoservicio de la web comercial: POST /api/v1/public/wp/checkout.
 * Autenticado por el token del sitio (scope read): el plugin lo llama server-side
 * con los datos mínimos de compra; devuelve la URL de pago de Mercado Pago.
 */
final class PublicCheckoutController
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function store(Request $request): JsonResponse
    {
        $site = $request->attributes->get('wp_site');
        \assert($site instanceof WpSite);

        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:2', 'max:300'],
            'email' => ['required', 'email', 'max:255'],
            'doc_type' => ['required', Rule::in(TaxIdValidator::TYPES)],
            'doc_number' => ['required', 'string', 'max:30'],
            'domain' => ['sometimes', 'nullable', 'string', 'max:253'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'addons' => ['sometimes', 'array', 'max:20'],
            'addons.*' => ['uuid'],
            'idempotency_key' => ['sometimes', 'string', 'max:64'],
        ]);

        return response()->json(['data' => $this->checkout->purchase($site, $data)], 201);
    }

    /** Complementos vendibles en línea del plan (para mostrarlos en el checkout). */
    public function addons(Request $request): JsonResponse
    {
        $site = $request->attributes->get('wp_site');
        \assert($site instanceof WpSite);

        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
        ]);

        return response()->json(['data' => $this->checkout->addonsFor($site, (string) $data['plan_id'], (string) ($data['currency'] ?? 'PEN'))]);
    }

    /** Previsualiza el descuento de un cupón para un plan (sin crear ni cobrar nada). */
    public function coupon(Request $request): JsonResponse
    {
        $site = $request->attributes->get('wp_site');
        \assert($site instanceof WpSite);

        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'coupon_code' => ['required', 'string', 'max:64'],
        ]);

        return response()->json(['data' => $this->checkout->previewCoupon($site, $data)]);
    }
}
