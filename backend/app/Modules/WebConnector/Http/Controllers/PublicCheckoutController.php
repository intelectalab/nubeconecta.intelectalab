<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Controllers;

use App\Modules\Billing\Services\CardPaymentService;
use App\Modules\Customers\Support\TaxIdValidator;
use App\Modules\WebConnector\Models\WpSite;
use App\Modules\WebConnector\Services\CheckoutService;
use App\Modules\WebConnector\Services\DomainPurchaseService;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Settings\SettingsReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * Checkout de autoservicio de la web comercial: POST /api/v1/public/wp/checkout.
 * El plugin de WordPress lo llama desde su servidor (scope read); una web a medida, desde
 * el navegador con la clave publicable (scope embed), solo si el proveedor lo activó (RN-WCN-026).
 * Devuelve la URL de pago de Mercado Pago.
 */
final class PublicCheckoutController
{
    private const NAMES = ['name' => 'nombre', 'holder_name' => 'persona de contacto', 'email' => 'correo electrónico', 'doc_type' => 'documento', 'doc_number' => 'número de documento', 'domain' => 'dominio', 'phone' => 'teléfono', 'address' => 'dirección', 'city' => 'ciudad', 'state' => 'departamento o región', 'postal_code' => 'código postal', 'country' => 'país'];

    public function __construct(private readonly CheckoutService $checkout, private readonly DomainPurchaseService $domains, private readonly CardPaymentService $cards, private readonly SettingsReader $settings) {}

    /** Qué puede vender el widget en esta web; con todo en false no dibuja botones de compra. */
    public function options(Request $request): JsonResponse
    {
        $enabled = $this->cards->enabled() && (! $this->fromBrowser($request) || $this->embedEnabled());

        return response()->json(['data' => ['enabled' => $enabled, 'domains_enabled' => $enabled && $this->domains->enabled()]])->header('Cache-Control', 'no-store');
    }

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
            // VPS/servidor: sistema operativo y región elegidos (se validan contra lo ofrecido en CheckoutService).
            'os' => ['sometimes', 'nullable', 'string', 'max:120'],
            'region' => ['sometimes', 'nullable', 'string', 'max:60'],
            'addons' => ['sometimes', 'array', 'max:20'],
            'addons.*' => ['uuid'],
            'idempotency_key' => ['sometimes', 'string', 'max:64'],
            // El plugin de WordPress aún no lo envía; el widget siempre.
            'accept_terms' => $this->fromBrowser($request) ? ['accepted'] : ['sometimes'],
        ], ['accept_terms.accepted' => 'Debe aceptar las condiciones para continuar.'], self::NAMES);
        unset($data['accept_terms']);
        $this->guardBrowserPurchase($request);

        return response()->json(['data' => $this->checkout->purchase($site, $data)], 201);
    }

    /** Disponibilidad y total con IGV de un dominio, antes de pagar (sin crear ni cobrar nada). */
    public function domainQuote(Request $request): JsonResponse
    {
        $this->assertEmbedEnabled($request);
        $data = $request->validate(['domain' => ['required', 'string', 'max:253'], 'currency' => ['sometimes', Rule::in(['PEN', 'USD'])]]);

        return response()->json(['data' => $this->domains->quote($this->site($request), $data['domain'], $data['currency'] ?? 'PEN')])->header('Cache-Control', 'no-store');
    }

    /** Compra de un dominio: datos del comprador y del titular; devuelve la URL de pago. */
    public function domain(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'name' => ['required', 'string', 'min:2', 'max:200'],
            // Con RUC, el registro pide además una persona de contacto.
            'holder_name' => ['required_if:doc_type,ruc', 'nullable', 'string', 'min:2', 'max:200'],
            'email' => ['required', 'email', 'max:255'],
            'doc_type' => ['required', Rule::in(TaxIdValidator::TYPES)],
            'doc_number' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:25', 'regex:/^\+\d{1,3}[ .-]?\d[\d .-]{5,16}$/'],
            'address' => ['required', 'string', 'min:4', 'max:200'],
            'city' => ['required', 'string', 'min:2', 'max:100'],
            'state' => ['required', 'string', 'min:2', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
            'country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'accept_terms' => ['accepted'],
            'currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
            'idempotency_key' => ['sometimes', 'string', 'max:64'],
        ], ['phone.regex' => 'Escriba el teléfono con su código de país, por ejemplo +51 999888777.', 'accept_terms.accepted' => 'Debe aceptar las condiciones para continuar.'], self::NAMES);
        $this->guardBrowserPurchase($request);
        $data['holder_name'] = ($data['holder_name'] ?? '') !== '' ? $data['holder_name'] : $data['name'];

        return response()->json(['data' => $this->domains->purchase($this->site($request), $data)], 201);
    }

    private function fromBrowser(Request $request): bool
    {
        return $request->attributes->get('wp_site_token_scope') === 'embed';
    }

    private function embedEnabled(): bool
    {
        return $this->settings->bool('web_connector.embed.checkout_enabled', false) && $this->settings->bool('orders.online.enabled', true);
    }

    private function assertEmbedEnabled(Request $request): void
    {
        if ($this->fromBrowser($request) && ! $this->embedEnabled()) {
            throw new ProblemException(409, 'embed_checkout_disabled', 'La compra en línea no está disponible por ahora en esta web. Escríbanos para continuar.');
        }
    }

    /** La clave publicable está a la vista: cada visitante tiene un máximo de compras iniciadas por hora. */
    private function guardBrowserPurchase(Request $request): void
    {
        $this->assertEmbedEnabled($request);
        if (! $this->fromBrowser($request)) {
            return;
        }
        $key = 'wcn-embed-buy:'.$this->site($request)->id.':'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        if (! RateLimiter::attempt($key, max(1, $this->settings->int('web_connector.embed.checkouts_per_hour', 10)), static fn () => true, 3600)) {
            throw new ProblemException(429, 'rate_limited', 'Ha iniciado muchas compras seguidas. Espere un momento o escríbanos.', [], ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
    }

    private function site(Request $request): WpSite
    {
        $site = $request->attributes->get('wp_site');
        \assert($site instanceof WpSite);

        return $site;
    }

    /** Complementos vendibles en línea del plan (para mostrarlos en el checkout). */
    public function addons(Request $request): JsonResponse
    {
        $this->assertEmbedEnabled($request);
        $site = $request->attributes->get('wp_site');
        \assert($site instanceof WpSite);

        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
        ]);

        return response()->json(['data' => $this->checkout->addonsFor($site, (string) $data['plan_id'], (string) ($data['currency'] ?? 'PEN'))]);
    }

    /** Opciones de un plan VPS/servidor: specs, imágenes de SO y regiones para el configurador. */
    public function vpsOptions(Request $request): JsonResponse
    {
        $this->assertEmbedEnabled($request);
        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'currency' => ['sometimes', Rule::in(['PEN', 'USD'])],
        ]);

        return response()->json(['data' => $this->checkout->vpsOptionsFor($this->site($request), (string) $data['plan_id'], (string) ($data['currency'] ?? 'PEN'))])
            ->header('Cache-Control', 'no-store');
    }

    /** Previsualiza el descuento de un cupón para un plan (sin crear ni cobrar nada). */
    public function coupon(Request $request): JsonResponse
    {
        $this->assertEmbedEnabled($request);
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
