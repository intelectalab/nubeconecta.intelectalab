<?php

namespace HubConnector\Rest;

use HubConnector\Api\Endpoints;
use HubConnector\Api\HubClient;

/**
 * Consulta de [hub_whois]: GET /wp-json/hub-connector/v1/whois?domain=&tlds=&suggestions=&whois=&currency= con
 * nonce hub_connector_domains (X-Hub-Domain-Nonce). Llama al sistema con el token del sitio y la IP
 * del visitante para los límites; no guarda nada.
 */
final class WhoisController
{
    public function __construct(private HubClient $client)
    {
    }

    /** @param \WP_REST_Request $request */
    public function handle($request)
    {
        $nonce = (string) ($request->get_header('x_hub_domain_nonce') ?? '');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'hub_connector_domains')) {
            return self::respond(['message' => __('La página caducó. Recárgala e inténtalo de nuevo.', 'hub-connector')], 403);
        }
        $domain = $request->get_param('domain');
        $domain = is_string($domain) ? trim($domain) : '';
        if ($domain === '' || strlen($domain) > 253) {
            return self::respond(['message' => __('Escribe un nombre o un dominio, por ejemplo miempresa.pe.', 'hub-connector')], 422);
        }
        $tlds = $request->get_param('tlds');
        $query = [
            'domain' => $domain,
            'tlds' => is_string($tlds) && preg_match('/^[a-z0-9.,-]{1,300}$/', $tlds) ? $tlds : null,
            'suggestions' => $request->get_param('suggestions') === '0' ? '0' : '1',
            'whois' => $request->get_param('whois') === '0' ? '0' : '1',
            'currency' => $request->get_param('currency') === 'USD' ? 'USD' : 'PEN',
        ];
        $response = $this->client->get(Endpoints::WHOIS, array_filter($query, static fn ($v) => $v !== null), null, ['X-Hub-Visitor-Ip' => FormRelayController::visitorIp()], 20);
        $status = (int) $response['status'];
        if ($status === 200 && is_array($response['data'] ?? null)) {
            return self::respond(['results' => $response['data']['results'] ?? [], 'suggestions' => $response['data']['suggestions'] ?? []], 200);
        }
        $messages = [
            409 => __('Todavía no hay extensiones a la venta en esta web.', 'hub-connector'),
            422 => __('Revisa el dominio escrito: solo letras, números y guiones.', 'hub-connector'),
            429 => __('Hiciste muchas consultas seguidas. Intenta de nuevo en unos minutos.', 'hub-connector'),
        ];

        return self::respond(['message' => $messages[$status] ?? __('No pudimos consultar ahora. Intenta de nuevo en unos minutos.', 'hub-connector')], isset($messages[$status]) ? $status : 503);
    }

    /** @param array<string, mixed> $data */
    private static function respond(array $data, int $status)
    {
        $response = new \WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }
}
