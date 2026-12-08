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
    private const FIELDS = ['plan_id', 'name', 'email', 'doc_type', 'doc_number', 'domain', 'currency'];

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
        if ($status === 422 && is_array($data['errors'] ?? null)) {
            return new \WP_REST_Response(['code' => 'validation', 'errors' => $data['errors']], 422);
        }

        $message = is_string($data['detail'] ?? null) ? $data['detail'] : __('No se pudo procesar la compra. Inténtalo más tarde.', 'hub-connector');

        return new \WP_REST_Response(['code' => 'error', 'message' => $message], $status >= 400 && $status < 600 ? $status : 502);
    }
}
