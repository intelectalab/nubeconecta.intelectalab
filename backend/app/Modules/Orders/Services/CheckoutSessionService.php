<?php

declare(strict_types=1);

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Contracts\OnlineGuestGateway;
use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use App\Modules\Orders\Models\CheckoutSession;
use App\Modules\WebConnector\Contracts\CaptchaVerifier;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Settings\SettingsReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confirmación de la compra en línea (M-ORD, Tramo 3a, historia 348). Convierte un carrito
 * abierto en una `checkout_session`: congela el total y el detalle (`snapshot`), liga al
 * cliente con sesión, registra la aceptación de términos (en `legal_acceptances`), el captcha
 * y si el correo está verificado, aplica los controles (límite de cliente nuevo y reglas de
 * revisión manual) y deja la compra en `open` o `manual_review`. No cobra: el pago es el Tramo 3b.
 *
 * Idempotente por `idempotency_key`; una sola compra activa por carrito (índice del esquema).
 */
final class CheckoutSessionService
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly SettingsReader $settings,
        private readonly CartService $carts,
        private readonly CaptchaVerifier $captcha,
        private readonly OnlineGuestGateway $guest,
    ) {}

    /**
     * @param  list<string>  $acceptedLegalVersionIds
     */
    public function createFromCart(
        string $cartToken,
        string $customerId,
        ?string $userId,
        array $acceptedLegalVersionIds,
        ?string $captchaToken,
        string $ip,
        ?string $userAgent,
        ?string $idempotencyKey,
        bool $captchaAlreadyVerified = false,
    ): CheckoutSession {
        $orgId = $this->organization->id();
        $cart = $this->carts->findByToken($cartToken);     // abierto y recalculado, o 404
        if ($cart->items->isEmpty() || (int) $cart->total_minor <= 0) {
            throw ProblemException::validation(['cart_token' => ['El carrito está vacío.']]);
        }

        // Idempotencia: la misma clave devuelve la misma compra, sin crear otra.
        $key = ($idempotencyKey !== null && trim($idempotencyKey) !== '') ? trim($idempotencyKey) : (string) Str::uuid();
        $existing = CheckoutSession::query()->where('idempotency_key', $key)->first();
        if ($existing !== null) {
            return $existing;
        }

        // Vence de forma perezosa las compras del carrito que pasaron su `expires_at` (un pago
        // abandonado no debe bloquear el carrito para siempre); así se libera el índice de "una activa".
        $this->expireStaleSessions($cart->id);

        // Una sola compra en curso por carrito (incluye las ya pagadas/completadas: ese carrito ya no admite otra).
        $active = CheckoutSession::query()->where('cart_id', $cart->id)
            ->whereIn('status', ['open', 'manual_review', 'awaiting_payment', 'awaiting_validation', 'paid', 'completed'])->exists();
        if ($active) {
            throw new ProblemException(409, 'checkout_in_progress', 'Ya hay una compra en curso para este carrito.');
        }

        // Captcha (si el proveedor está activo): un token inválido no pasa. Se omite si ya se verificó
        // en una capa anterior (checkout de invitado), porque el token del proveedor es de un solo uso.
        if (! $captchaAlreadyVerified && $this->captcha->enabled() && ! $this->captcha->verify($captchaToken, $ip)) {
            throw ProblemException::validation(['captcha_token' => ['No pudimos verificar que eres una persona. Inténtalo de nuevo.']]);
        }

        $brandId = (string) $cart->brand_id;
        $customer = DB::table('customers')->where('organization_id', $orgId)->where('id', $customerId)->first(['email', 'country', 'created_at']);
        if ($customer === null) {
            throw ProblemException::validation(['cart_token' => ['Tu cuenta no está disponible para comprar.']]);
        }
        $acceptedIds = $this->validateLegalVersions($orgId, $brandId, $acceptedLegalVersionIds);
        // Invitado (sin usuario): el correo se verifica con código antes de pagar; con sesión de
        // portal, se hereda el estado del usuario.
        $emailVerifiedAt = $userId !== null ? DB::table('users')->where('id', $userId)->value('email_verified_at') : null;

        $snapshot = $this->snapshot($cart);
        $total = (int) $cart->total_minor;
        [$status, $reason, $flags] = $this->evaluateRisk($orgId, $brandId, (string) $customerId, $cart, $customer, $total);

        $session = new CheckoutSession;
        $session->forceFill([
            'organization_id' => $orgId,
            'cart_id' => $cart->id,
            'customer_id' => $customerId,
            'user_id' => $userId,
            'brand_id' => $brandId,
            'idempotency_key' => $key,
            'status' => $status,
            'currency' => (string) $cart->currency,
            'total_minor' => $total,
            'snapshot' => $snapshot,
            'terms_accepted_at' => now(),
            'email_verified_at' => $emailVerifiedAt,
            'captcha_verified_at' => now(),
            'risk_flags' => $flags,
            'review_reason' => $reason,
            'ip_hash' => hash_hmac('sha256', $ip, (string) config('app.key')),
            'expires_at' => now()->addHours(max(1, $this->settings->int('orders.online.checkout_expiry_hours', 48))),
        ]);

        try {
            $session->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Carrera: otra petición creó la compra activa del carrito entre la comprobación y el insert.
            throw new ProblemException(409, 'checkout_in_progress', 'Ya hay una compra en curso para este carrito.');
        }

        // `legal_acceptances` exige usuario (user_id NOT NULL): solo con sesión de portal. En la
        // compra de invitado la aceptación queda en la propia sesión (terms_accepted_at); el volcado
        // a la bitácora legal, cuando el usuario nace al pagar, queda para un paso posterior.
        if ($userId !== null) {
            $this->recordLegalAcceptances($orgId, $brandId, (string) $customerId, $userId, (string) $session->id, $acceptedIds, $ip, $userAgent);
        }

        return $session;
    }

    /**
     * Confirma la compra de un INVITADO (sin sesión de portal): crea o encuentra su ficha de
     * cliente desde los datos del formulario (regla P2 documento↔correo), confirma el carrito en
     * una `checkout_session` sin usuario y le envía por correo un código para verificar su correo
     * antes de pagar. El usuario de portal y sus credenciales nacen al pagar (listener de
     * autoservicio). El token del carrito es la credencial del invitado para las siguientes llamadas.
     *
     * @param  array<string, mixed>  $buyer  name, email, doc_type, doc_number
     * @param  list<string>  $acceptedLegalVersionIds
     */
    public function createForGuest(
        string $cartToken,
        array $buyer,
        array $acceptedLegalVersionIds,
        ?string $captchaToken,
        string $ip,
        ?string $userAgent,
        ?string $idempotencyKey,
    ): CheckoutSession {
        $cart = $this->carts->findByToken($cartToken);   // abierto y recalculado, o 404

        // Valida ANTES de tocar el padrón de clientes: un carrito vacío, un captcha inválido o una
        // versión legal no vigente no deben dejar una ficha de cliente huérfana en la organización.
        if ($cart->items->isEmpty() || (int) $cart->total_minor <= 0) {
            throw ProblemException::validation(['cart_token' => ['El carrito está vacío.']]);
        }
        if ($this->captcha->enabled() && ! $this->captcha->verify($captchaToken, $ip)) {
            throw ProblemException::validation(['captcha_token' => ['No pudimos verificar que eres una persona. Inténtalo de nuevo.']]);
        }
        $this->validateLegalVersions($this->organization->id(), (string) $cart->brand_id, $acceptedLegalVersionIds);

        $customerId = $this->guest->findOrCreateCustomer($buyer, (string) $cart->brand_id, (string) $cart->currency);

        $session = $this->createFromCart(
            cartToken: $cartToken,
            customerId: $customerId,
            userId: null,
            acceptedLegalVersionIds: $acceptedLegalVersionIds,
            captchaToken: $captchaToken,
            ip: $ip,
            userAgent: $userAgent,
            idempotencyKey: $idempotencyKey,
            captchaAlreadyVerified: true,   // ya se verificó arriba; el token del proveedor es de un solo uso
        );

        // Primer alta de la sesión (no un reintento idempotente ni una ya verificada): envía el código.
        if ($session->email_verified_at === null && $session->email_verification_sent_at === null) {
            $this->issueEmailVerificationCode($session, (string) ($buyer['email'] ?? ''));
        }

        return $session;
    }

    /**
     * La compra de un invitado, autorizada por el token de SU carrito (no hay sesión de portal):
     * 404 si el token no corresponde al carrito de la compra.
     */
    public function forGuest(string $id, string $cartToken): CheckoutSession
    {
        $session = CheckoutSession::query()->find($id);
        $tokenHash = hash('sha256', trim($cartToken));
        if ($session === null || $session->cart === null || ! hash_equals((string) $session->cart->token_hash, $tokenHash)) {
            throw ProblemException::notFound();
        }

        return $session;
    }

    /** Verifica el código enviado al correo del invitado y marca el correo como verificado. */
    public function verifyEmail(CheckoutSession $session, string $code): CheckoutSession
    {
        if ($session->email_verified_at !== null) {
            return $session;   // idempotente
        }
        $code = trim($code);
        $expected = (string) $session->email_verification_code_hash;
        if ($expected === '' || $session->email_verification_expires_at === null || $session->email_verification_expires_at->isPast()) {
            throw ProblemException::validation(['code' => ['El código venció. Pide uno nuevo.']]);
        }
        if (! hash_equals($expected, $this->hashCode($code))) {
            // Cuenta el intento fallido por sesión e invalida el código al llegar al tope (evita la fuerza
            // bruta de los 6 dígitos; el límite por IP no basta si se reparte entre muchas IP).
            $max = max(1, $this->settings->int('orders.online.email_verification_max_attempts', 5));
            $attempts = (int) $session->email_verification_attempts + 1;
            if ($attempts >= $max) {
                $session->forceFill([
                    'email_verification_attempts' => $attempts,
                    'email_verification_code_hash' => null,
                    'email_verification_expires_at' => null,
                ])->save();
                throw ProblemException::validation(['code' => ['Demasiados intentos. Pide un código nuevo.']]);
            }
            $session->forceFill(['email_verification_attempts' => $attempts])->save();
            throw ProblemException::validation(['code' => ['El código no es correcto.']]);
        }

        $session->forceFill([
            'email_verified_at' => now(),
            'email_verification_code_hash' => null,
            'email_verification_expires_at' => null,
        ])->save();

        return $session;
    }

    /** Reenvía el código de verificación del invitado (acotado por un intervalo mínimo). */
    public function resendEmailVerification(CheckoutSession $session, string $email): CheckoutSession
    {
        if ($session->email_verified_at !== null) {
            return $session;
        }
        $waitSeconds = max(0, $this->settings->int('orders.online.email_verification_resend_seconds', 60));
        if ($session->email_verification_sent_at !== null && $session->email_verification_sent_at->gt(now()->subSeconds($waitSeconds))) {
            throw new ProblemException(429, 'verification_resend_too_soon', 'Espera un momento antes de pedir otro código.');
        }
        $this->issueEmailVerificationCode($session, $email);

        return $session;
    }

    /** Genera un código de 6 dígitos, guarda su hash y vencimiento, y lo envía por correo. */
    private function issueEmailVerificationCode(CheckoutSession $session, string $email): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutes = max(1, $this->settings->int('orders.online.email_verification_ttl_minutes', 15));
        $session->forceFill([
            'email_verification_code_hash' => $this->hashCode($code),
            'email_verification_expires_at' => now()->addMinutes($minutes),
            'email_verification_sent_at' => now(),
            'email_verification_attempts' => 0,   // un código nuevo reinicia el contador de intentos
        ])->save();

        $email = $email !== '' ? $email : (string) DB::table('customers')->where('id', $session->customer_id)->value('email');
        $this->guest->sendEmailVerificationCode((string) $session->customer_id, (string) $session->brand_id, $email, $code);
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    /** La compra del cliente, por id; 404 si no es suya o no existe. */
    public function forCustomer(string $id, string $customerId): CheckoutSession
    {
        $session = CheckoutSession::query()->where('customer_id', $customerId)->find($id);
        if ($session === null) {
            throw ProblemException::notFound();
        }

        return $session;
    }

    /**
     * Anula una compra que aún no tiene un pago en curso. Una vez iniciado el pago
     * (`awaiting_payment`/`awaiting_validation`) ya no se anula: se deja completar o vencer, para que
     * no exista la carrera "anular aquí y pagar en la pestaña de la pasarela" (que dejaría pedido
     * cobrado contra una compra anulada). El pago abandonado vence por `expires_at`.
     */
    public function cancel(CheckoutSession $session): CheckoutSession
    {
        if (! in_array($session->status, ['open', 'manual_review'], true)) {
            throw ProblemException::badRequest('Esta compra ya no se puede anular.');
        }
        $session->status = 'cancelled';
        $session->save();

        return $session;
    }

    /** Vence las compras del carrito que pasaron su `expires_at` y no han llegado al pago confirmado. */
    private function expireStaleSessions(string $cartId): void
    {
        CheckoutSession::query()
            ->where('cart_id', $cartId)
            ->whereIn('status', ['open', 'manual_review', 'awaiting_payment', 'awaiting_validation'])
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    // --- internos -------------------------------------------------------------------

    /**
     * Valida que cada versión aceptada sea la publicada de un documento legal de la marca, y
     * exige la de los términos si la marca la tiene. 422 si alguna ya no está vigente.
     *
     * @param  list<string>  $acceptedIds
     * @return list<string>
     */
    private function validateLegalVersions(string $orgId, string $brandId, array $acceptedIds): array
    {
        $acceptedIds = array_values(array_unique(array_filter(array_map('strval', $acceptedIds))));
        $published = DB::table('legal_documents as d')
            ->join('legal_document_versions as v', 'v.id', '=', 'd.published_version_id')
            ->where('d.organization_id', $orgId)->where('d.brand_id', $brandId)->whereNull('d.deleted_at')
            ->where('v.status', 'published')
            ->get(['v.id as version_id', 'd.kind']);
        $publishedIds = $published->pluck('version_id')->map(static fn ($v): string => (string) $v)->all();

        foreach ($acceptedIds as $id) {
            if (! in_array($id, $publishedIds, true)) {
                throw ProblemException::validation(['accepted_legal_document_version_ids' => ['Una de las versiones aceptadas ya no está vigente. Vuelve a cargar la página.']]);
            }
        }
        $termsVersion = $published->firstWhere('kind', 'terms');
        if ($termsVersion !== null && ! in_array((string) $termsVersion->version_id, $acceptedIds, true)) {
            throw ProblemException::validation(['accepted_legal_document_version_ids' => ['Debes aceptar los términos y condiciones vigentes.']]);
        }

        return $acceptedIds;
    }

    /**
     * Deja constancia de solo inserción de cada aceptación, ligada a la compra (contexto `checkout`).
     *
     * @param  list<string>  $versionIds
     */
    private function recordLegalAcceptances(string $orgId, string $brandId, string $customerId, string $userId, string $sessionId, array $versionIds, string $ip, ?string $userAgent): void
    {
        foreach ($versionIds as $versionId) {
            DB::table('legal_acceptances')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $orgId,
                'legal_document_version_id' => $versionId,
                'customer_id' => $customerId,
                'user_id' => $userId,
                'context' => 'checkout',
                'checkout_session_id' => $sessionId,
                'ip_hash' => hash_hmac('sha256', $ip, (string) config('app.key')),
                'user_agent_hash' => hash_hmac('sha256', substr((string) $userAgent, 0, 500), (string) config('app.key')),
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Congela el detalle del carrito para que el total mostrado se respete al pagar.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Cart $cart): array
    {
        return [
            'cart_id' => (string) $cart->id,
            'brand_id' => (string) $cart->brand_id,
            'currency' => (string) $cart->currency,
            'coupon_id' => $cart->coupon_id !== null ? (string) $cart->coupon_id : null,
            'subtotal_minor' => (int) $cart->subtotal_minor,
            'discount_minor' => (int) $cart->discount_minor,
            'tax_minor' => (int) $cart->tax_minor,
            'total_minor' => (int) $cart->total_minor,
            'items' => $cart->items->map(fn (CartItem $i): array => [
                'id' => (string) $i->id,
                'product_id' => (string) $i->product_id,
                'plan_id' => $i->plan_id !== null ? (string) $i->plan_id : null,
                'parent_item_id' => $i->parent_item_id !== null ? (string) $i->parent_item_id : null,
                'quantity' => (string) $i->quantity,
                'unit_price_minor' => (int) $i->unit_price_minor,
                'domain_name' => $i->domain_name,
                'domain_action' => $i->domain_action,
                'config' => (array) $i->config,
            ])->all(),
        ];
    }

    /**
     * Controles antifraude: límite de compras de cliente nuevo y reglas de revisión manual
     * (total máximo por moneda, cantidad máxima de dominios). Mientras un umbral sea null, esa
     * regla no se aplica. País≠IP y correo desechable quedan para una iteración posterior.
     *
     * @return array{0: string, 1: ?string, 2: list<string>}
     */
    private function evaluateRisk(string $orgId, string $brandId, string $customerId, Cart $cart, object $customer, int $total): array
    {
        $flags = [];

        $windowDays = max(0, $this->settings->int('orders.online.new_customer_window_days', 30));
        $isNew = $customer->created_at !== null && \Illuminate\Support\Carbon::parse($customer->created_at)->gt(now()->subDays($windowDays));
        if ($isNew) {
            $max = max(0, $this->settings->int('orders.online.new_customer_max_open_checkouts', 2));
            $open = CheckoutSession::query()->where('customer_id', $customerId)
                ->whereIn('status', ['open', 'manual_review', 'awaiting_payment', 'awaiting_validation', 'paid', 'completed'])->count();
            if ($open >= $max) {
                $flags[] = 'new_customer_limit';
            }
        }

        $rules = (array) ($this->settings->get('orders.online.manual_review_rules') ?? []);
        $maxTotal = $rules['max_total_minor'][(string) $cart->currency] ?? null;
        if ($maxTotal !== null && $total > (int) $maxTotal) {
            $flags[] = 'max_total';
        }
        $maxDomains = $rules['max_domains'] ?? null;
        if ($maxDomains !== null) {
            $domains = $cart->items->filter(fn (CartItem $i): bool => $i->domain_action !== null)->count();
            if ($domains > (int) $maxDomains) {
                $flags[] = 'max_domains';
            }
        }

        if ($flags === []) {
            return ['open', null, []];
        }

        return ['manual_review', 'Reglas disparadas: '.implode(', ', $flags), array_values($flags)];
    }
}
