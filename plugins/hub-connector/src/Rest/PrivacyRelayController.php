<?php

namespace HubConnector\Rest;

use HubConnector\Api\Endpoints;
use HubConnector\Api\HubClient;

/**
 * Relay de solicitudes de datos personales (ARCO, Ley 29733): el navegador envía
 * el formulario a POST /wp-json/hub-connector/v1/privacy-request (con nonce
 * hub_connector_privacy); aquí se reenvía server-side al sistema con el token del
 * sitio y se devuelve la constancia (código + plazo). No guarda datos localmente.
 */
class PrivacyRelayController
{
    private const FIELDS = ['request_type', 'requester_name', 'requester_email', 'requester_document_type', 'requester_document_number', 'detail', 'website', 'captcha_token'];

    public function __construct(private HubClient $client) {}

    public function handle($request)
    {
        $nonce = (string) ($request->get_header('x_hub_privacy_nonce') ?? '');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'hub_connector_privacy')) {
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
                $body[$field] = $field === 'detail' ? sanitize_textarea_field((string) $input[$field]) : sanitize_text_field((string) $input[$field]);
            }
        }

        $headers = ['X-Hub-Visitor-Ip' => FormRelayController::visitorIp()];
        if (empty($body['idempotency_key'])) {
            $headers['Idempotency-Key'] = wp_generate_uuid4();
        }

        $response = $this->client->post(Endpoints::PRIVACY_REQUEST, $body, $headers);
        $status = (int) ($response['status'] ?? 0);
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        if ($status === 201 || $status === 200) {
            return new \WP_REST_Response(['ok' => true, 'data' => [
                'code' => $data['code'] ?? '',
                'message' => $data['message'] ?? '',
                'due_at' => $data['due_at'] ?? null,
            ]], 200);
        }
        if ($status === 422 && is_array($response['errors'] ?? null) && $response['errors'] !== []) {
            return new \WP_REST_Response(['code' => 'validation', 'errors' => $response['errors']], 422);
        }

        $message = (is_string($response['detail'] ?? null) && $response['detail'] !== '')
            ? (string) $response['detail']
            : __('No se pudo registrar la solicitud. Inténtalo más tarde.', 'hub-connector');

        return new \WP_REST_Response(['code' => 'error', 'message' => $message], $status >= 400 && $status < 600 ? $status : 502);
    }
}
