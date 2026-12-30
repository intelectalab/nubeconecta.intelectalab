<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers;

use App\Modules\Orders\Contracts\CheckoutPayments;
use App\Modules\Orders\Http\Resources\PublicCheckoutSessionResource;
use App\Modules\Orders\Services\CheckoutSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compra en línea del comprador INVITADO (M-ORD, Tramo 3, prototipo del carrito §25). API pública
 * sin sesión: la organización sale del host (ResolveTenantFromHost) y la credencial del invitado es
 * el token de SU carrito. Confirma el carrito en una `checkout_session` sin usuario, verifica el
 * correo con un código antes de pagar, y cobra con tarjeta. El acceso al portal y las credenciales
 * del comprador nacen AL PAGAR (listener de autoservicio), no en el checkout. El precio lo fija
 * siempre el servidor (snapshot congelado); el navegador nunca lo envía.
 */
final class PublicCheckoutSessionController
{
    public function __construct(
        private readonly CheckoutSessionService $sessions,
        private readonly CheckoutPayments $payments,
    ) {}

    /** POST /public/checkout-sessions — confirma el carrito del invitado y envía el código al correo. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cart_token' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:200'],
            'doc_type' => ['required', 'string', 'in:dni,ruc,ce,passport,foreign_tax_id'],
            'doc_number' => ['required', 'string', 'max:20'],
            'accept_terms' => ['accepted'],
            'captcha_token' => ['nullable', 'string', 'max:4096'],
            'accepted_legal_document_version_ids' => ['present', 'array'],
            'accepted_legal_document_version_ids.*' => ['string', 'uuid'],
        ], ['accept_terms.accepted' => 'Debes aceptar los términos para continuar.']);

        $session = $this->sessions->createForGuest(
            cartToken: $data['cart_token'],
            buyer: [
                'name' => $data['name'],
                'email' => $data['email'],
                'doc_type' => $data['doc_type'],
                'doc_number' => $data['doc_number'],
            ],
            acceptedLegalVersionIds: array_values($data['accepted_legal_document_version_ids']),
            captchaToken: $data['captcha_token'] ?? null,
            ip: (string) $request->ip(),
            userAgent: $request->userAgent(),
            idempotencyKey: $request->header('Idempotency-Key'),
        );

        return (new PublicCheckoutSessionResource($session))->response()->setStatusCode(201);
    }

    /** POST /public/checkout-sessions/{id}/verify-email — confirma el código enviado al correo. */
    public function verifyEmail(Request $request, string $id): JsonResource
    {
        $data = $request->validate([
            'cart_token' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $session = $this->sessions->forGuest($id, $data['cart_token']);

        return new PublicCheckoutSessionResource($this->sessions->verifyEmail($session, $data['code']));
    }

    /** POST /public/checkout-sessions/{id}/resend-verification — reenvía el código al correo. */
    public function resendVerification(Request $request, string $id): JsonResource
    {
        $data = $request->validate(['cart_token' => ['required', 'string', 'max:64']]);
        $session = $this->sessions->forGuest($id, $data['cart_token']);

        return new PublicCheckoutSessionResource($this->sessions->resendEmailVerification($session, ''));
    }

    /** GET /public/checkout-sessions/{id}?cart_token=… — estado de la compra. */
    public function show(Request $request, string $id): JsonResource
    {
        $data = $request->validate(['cart_token' => ['required', 'string', 'max:64']]);

        return new PublicCheckoutSessionResource($this->sessions->forGuest($id, $data['cart_token']));
    }

    /** POST /public/checkout-sessions/{id}/cancel — anula la compra. */
    public function cancel(Request $request, string $id): JsonResource
    {
        $data = $request->validate(['cart_token' => ['required', 'string', 'max:64']]);
        $session = $this->sessions->forGuest($id, $data['cart_token']);

        return new PublicCheckoutSessionResource($this->sessions->cancel($session));
    }

    /** POST /public/checkout-sessions/{id}/pay — arranca el pago con tarjeta (requiere correo verificado). */
    public function pay(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'cart_token' => ['required', 'string', 'max:64'],
            'return_url' => ['nullable', 'url', 'max:2048'],
        ]);
        $session = $this->sessions->forGuest($id, $data['cart_token']);
        $result = $this->payments->start($session, $request->header('Idempotency-Key'), $data['return_url'] ?? null);

        return response()->json(['data' => $result + [
            'checkout_session' => (new PublicCheckoutSessionResource($session->refresh()))->resolve($request),
        ]]);
    }
}
