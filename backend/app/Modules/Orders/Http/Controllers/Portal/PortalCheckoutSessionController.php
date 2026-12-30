<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers\Portal;

use App\Modules\Customers\Support\PortalCustomer;
use App\Modules\Orders\Contracts\CheckoutPayments;
use App\Modules\Orders\Http\Resources\PortalCheckoutSessionResource;
use App\Modules\Orders\Services\CheckoutSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compra en línea desde el portal del cliente (M-ORD, Tramos 3a y 3b). Confirma el carrito en una
 * `checkout_session` (congela total, términos, captcha, correo verificado y reglas de riesgo),
 * la consulta, la anula y arranca el pago con tarjeta (3b). El cumplimiento (pedido, servicios,
 * dominio y cierre de la sesión) ocurre al confirmarse el pago, reusando el flujo de autoservicio.
 */
final class PortalCheckoutSessionController
{
    public function __construct(
        private readonly CheckoutSessionService $sessions,
        private readonly CheckoutPayments $payments,
    ) {}

    /** POST /portal/checkout-sessions — confirma el carrito y crea la compra. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cart_token' => ['required', 'string', 'max:64'],
            'accept_terms' => ['accepted'],
            'captcha_token' => ['nullable', 'string', 'max:4096'],
            'accepted_legal_document_version_ids' => ['present', 'array'],
            'accepted_legal_document_version_ids.*' => ['string', 'uuid'],
        ], ['accept_terms.accepted' => 'Debes aceptar los términos para continuar.']);

        $session = $this->sessions->createFromCart(
            cartToken: $data['cart_token'],
            customerId: PortalCustomer::id($request),
            userId: (string) $request->user()->getAuthIdentifier(),
            acceptedLegalVersionIds: array_values($data['accepted_legal_document_version_ids']),
            captchaToken: $data['captcha_token'] ?? null,
            ip: (string) $request->ip(),
            userAgent: $request->userAgent(),
            idempotencyKey: $request->header('Idempotency-Key'),
        );

        return (new PortalCheckoutSessionResource($session))->response()->setStatusCode(201);
    }

    /** GET /portal/checkout-sessions/{id} — estado de la compra. */
    public function show(Request $request, string $id): JsonResource
    {
        return new PortalCheckoutSessionResource($this->sessions->forCustomer($id, PortalCustomer::id($request)));
    }

    /** POST /portal/checkout-sessions/{id}/cancel — anula la compra. */
    public function cancel(Request $request, string $id): JsonResource
    {
        $session = $this->sessions->forCustomer($id, PortalCustomer::id($request));

        return new PortalCheckoutSessionResource($this->sessions->cancel($session));
    }

    /** POST /portal/checkout-sessions/{id}/pay — arranca el pago con tarjeta (Tramo 3b). */
    public function pay(Request $request, string $id): JsonResponse
    {
        $session = $this->sessions->forCustomer($id, PortalCustomer::id($request));
        $result = $this->payments->start($session, $request->header('Idempotency-Key'));

        return response()->json(['data' => $result + [
            'checkout_session' => (new PortalCheckoutSessionResource($session->refresh()))->resolve($request),
        ]]);
    }
}
