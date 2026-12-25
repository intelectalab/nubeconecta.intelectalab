<?php

namespace HubConnector\Rest;

use HubConnector\Api\Endpoints;
use HubConnector\Api\HubClient;

/**
 * Relay del checkout de autoservicio: el navegador envía los datos mínimos de
 * compra a POST /wp-json/hub-connector/v1/checkout (con nonce hub_connector_checkout);
 * aquí se reenvían server-side al sistema con el token del sitio, y se devuelve la
 * URL de pago de Mercado Pago para redirigir. El precio SIEMPRE lo pone el sistema.
 */
class CheckoutRelayController
{
    private const FIELDS = ['plan_id', 'name', 'email', 'doc_type', 'doc_number', 'domain', 'currency', 'coupon_code'];

    public function __construct(private HubClient $client) {}

    public function handle($request)
    {
        $nonce = (string) ($request->get_header('x_hub_checkout_nonce') ?? '');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'hub_connector_checkout')) {
            return new \WP_REST_Response(['code' => 'invalid_nonce', 'message' => __('La página caducó. Recárgala e inténtalo de nuevo.', 'hub-connector')], 403);
        }
        $raw = $request->get_body();
        if (strlen((string) $raw) > 8000) {
            return new \WP_REST_Response(['code' => 'payload_too_large'], 413);
        }
        $input = json_decode((string) $raw, true);
        if (!is_array($input)) {
            return new \WP_REST_Response(['code' => 'bad_request'], 400);
        }

        $body = [];
        foreach (self::FIELDS as $field) {
            if (isset($input[$field]) && is_scalar($input[$field])) {
                $body[$field] = sanitize_text_field((string) $input[$field]);
            }
        }
        // Complementos elegidos: lista de ids (uuid) de producto complementario.
        if (isset($input['addons']) && is_array($input['addons'])) {
            $addons = [];
            foreach (array_slice($input['addons'], 0, 20) as $addon) {
                if (is_scalar($addon)) {
                    $value = sanitize_text_field((string) $addon);
                    if ($value !== '' && ! in_array($value, $addons, true)) {
                        $addons[] = $value;
                    }
                }
            }
            if ($addons !== []) {
                $body['addons'] = $addons;
            }
        }

        $headers = ['X-Hub-Visitor-Ip' => FormRelayController::visitorIp()];
        if (empty($body['idempotency_key'])) {
            $body['idempotency_key'] = wp_generate_uuid4();
        }

        $response = $this->client->post(Endpoints::CHECKOUT, $body, $headers);
        $status = (int) ($response['status'] ?? 0);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        if ($status === 201 || $status === 200) {
            $url = is_string($data['redirect_url'] ?? null) ? $data['redirect_url'] : '';
            if (!preg_match('#^https://#', $url)) {
                return new \WP_REST_Response(['code' => 'no_redirect', 'message' => __('No se pudo iniciar el pago. Inténtalo de nuevo.', 'hub-connector')], 502);
            }

            return new \WP_REST_Response(['ok' => true, 'redirect_url' => $url, 'invoice_number' => $data['invoice_number'] ?? null], 200);
        }
        // Los errores del backend llegan en el nivel superior de la respuesta del HubClient
        // (no bajo 'data'): 'errors' (validación) y 'detail' (mensaje legible del problema).
        if ($status === 422 && is_array($response['errors'] ?? null) && $response['errors'] !== []) {
            return new \WP_REST_Response(['code' => 'validation', 'errors' => self::mapFieldErrors($response['errors'])], 422);
        }

        $message = (is_string($response['detail'] ?? null) && $response['detail'] !== '')
            ? (string) $response['detail']
            : __('No se pudo procesar la compra. Inténtalo más tarde.', 'hub-connector');

        return new \WP_REST_Response(['code' => 'error', 'message' => $message], $status >= 400 && $status < 600 ? $status : 502);
    }

    /** Disponibilidad y total con IGV de un dominio; no crea ni cobra nada. */
    public function domainQuote($request)
    {
        if (!self::validNonce($request)) {
            return self::expired();
        }
        $domain = $request->get_param('domain');
        $response = $this->client->get(Endpoints::CHECKOUT_DOMAIN, ['domain' => is_string($domain) ? substr($domain, 0, 253) : '', 'currency' => $request->get_param('currency') === 'USD' ? 'USD' : 'PEN'], null, ['X-Hub-Visitor-Ip' => FormRelayController::visitorIp()], 20);
        $status = (int) ($response['status'] ?? 0);
        $out = $status === 200 && is_array($response['data'] ?? null) ? new \WP_REST_Response($response['data'], 200) : self::problem($response, $status);
        $out->header('Cache-Control', 'no-store');

        return $out;
    }

    /** Compra de un dominio: reenvía los datos del titular y devuelve la URL de pago. */
    public function domain($request)
    {
        if (!self::validNonce($request)) {
            return self::expired();
        }
        $raw = (string) $request->get_body();
        $input = strlen($raw) <= 8000 ? json_decode($raw, true) : null;
        if (!is_array($input)) {
            return new \WP_REST_Response(['code' => 'bad_request'], 400);
        }
        $body = ['accept_terms' => ($input['accept_terms'] ?? false) === true];
        foreach (['domain', 'currency', 'name', 'holder_name', 'email', 'doc_type', 'doc_number', 'phone', 'address', 'city', 'state', 'postal_code', 'country', 'idempotency_key'] as $field) {
            if (isset($input[$field]) && is_scalar($input[$field])) {
                $body[$field] = sanitize_text_field((string) $input[$field]);
            }
        }
        $response = $this->client->post(Endpoints::CHECKOUT_DOMAIN, $body, ['X-Hub-Visitor-Ip' => FormRelayController::visitorIp()]);
        $status = (int) ($response['status'] ?? 0);
        $url = $response['data']['redirect_url'] ?? null;
        if ($status === 201 && is_string($url) && preg_match('#^https://#', $url)) {
            return new \WP_REST_Response(['ok' => true, 'redirect_url' => $url], 200);
        }

        return self::problem($response, $status);
    }

    private static function validNonce($request): bool
    {
        $nonce = (string) ($request->get_header('x_hub_checkout_nonce') ?? '');

        return $nonce !== '' && (bool) wp_verify_nonce($nonce, 'hub_connector_checkout');
    }

    private static function expired()
    {
        return new \WP_REST_Response(['code' => 'invalid_nonce', 'message' => __('La página caducó. Recárgala e inténtalo de nuevo.', 'hub-connector')], 403);
    }

    /** @param array<string, mixed> $response */
    private static function problem(array $response, int $status)
    {
        $errors = is_array($response['errors'] ?? null) ? self::mapFieldErrors($response['errors']) : [];
        $message = $errors !== [] && isset($errors['domain'][0]) ? $errors['domain'][0]
            : ($errors === [] && $status < 500 && is_string($response['detail'] ?? null) && $response['detail'] !== '' ? $response['detail'] : null);

        return new \WP_REST_Response(array_filter(['code' => $errors !== [] ? 'validation' : 'error', 'errors' => $errors, 'message' => $message ?? ($errors === [] ? __('No se pudo procesar ahora. Inténtalo en unos minutos.', 'hub-connector') : null)]), $status >= 400 && $status < 600 ? $status : 502);
    }

    /**
     * Previsualiza el descuento de un cupón para el plan elegido (mismo nonce que la compra):
     * reenvía plan_id/currency/coupon_code al sistema y devuelve el total con y sin descuento,
     * para mostrarlo antes de pagar. No crea cliente ni factura.
     */
    public function coupon($request)
    {
        $nonce = (string) ($request->get_header('x_hub_checkout_nonce') ?? '');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'hub_connector_checkout')) {
            return new \WP_REST_Response(['code' => 'invalid_nonce', 'message' => __('La página caducó. Recárgala e inténtalo de nuevo.', 'hub-connector')], 403);
        }
        $input = json_decode((string) $request->get_body(), true);
        if (!is_array($input)) {
            return new \WP_REST_Response(['code' => 'bad_request'], 400);
        }

        $body = [];
        foreach (['plan_id', 'currency', 'coupon_code'] as $field) {
            if (isset($input[$field]) && is_scalar($input[$field])) {
                $body[$field] = sanitize_text_field((string) $input[$field]);
            }
        }

        $response = $this->client->post(Endpoints::CHECKOUT_COUPON, $body);
        $status = (int) ($response['status'] ?? 0);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        if ($status === 200 && isset($data['amount_minor'])) {
            return new \WP_REST_Response(['ok' => true, 'data' => [
                'code' => $data['code'] ?? '',
                'currency' => $data['currency'] ?? '',
                'original_minor' => (int) ($data['original_minor'] ?? 0),
                'discount_minor' => (int) ($data['discount_minor'] ?? 0),
                'amount_minor' => (int) ($data['amount_minor'] ?? 0),
            ]], 200);
        }
        if ($status === 422 && is_array($response['errors'] ?? null) && $response['errors'] !== []) {
            return new \WP_REST_Response(['code' => 'validation', 'errors' => self::mapFieldErrors($response['errors'])], 422);
        }

        $message = (is_string($response['detail'] ?? null) && $response['detail'] !== '')
            ? (string) $response['detail']
            : __('No se pudo validar el cupón. Inténtalo de nuevo.', 'hub-connector');

        return new \WP_REST_Response(['code' => 'error', 'message' => $message], $status >= 400 && $status < 600 ? $status : 502);
    }

    /**
     * Traduce las claves de campo del sistema (modelo de cliente) a los nombres de los
     * campos del formulario de checkout, para que el error aparezca bajo el campo correcto.
     *
     * @param  array<string, mixed>  $errors
     * @return array<string, array<int, string>>
     */
    private static function mapFieldErrors(array $errors): array
    {
        $map = ['tax_id' => 'doc_number', 'tax_id_type' => 'doc_type', 'legal_name' => 'name'];
        $out = [];
        foreach ($errors as $key => $messages) {
            $field = $map[(string) $key] ?? (string) $key;
            $list = is_array($messages) ? array_values($messages) : [$messages];
            $out[$field] = array_values(array_map('strval', $list));
        }

        return $out;
    }
}
