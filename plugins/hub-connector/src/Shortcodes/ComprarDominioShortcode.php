<?php

namespace HubConnector\Shortcodes;

/**
 * [hub_comprar_dominio url_condiciones="" url_buscar=""]: página de compra de un dominio. Lee
 * ?dominio= o ?nombre= (lo que envían [hub_whois] y el widget), muestra disponibilidad y total con
 * IGV, y pide los datos del titular. El pago se hace en Mercado Pago; al confirmarse, el sistema
 * registra el dominio. El precio y la disponibilidad los decide SIEMPRE el sistema.
 */
final class ComprarDominioShortcode extends AbstractShortcode
{
    public function tag(): string
    {
        return 'hub_comprar_dominio';
    }

    protected function defaults(): array
    {
        return ['moneda' => 'PEN', 'url_condiciones' => '', 'url_buscar' => ''];
    }

    protected function render(array $atts): string
    {
        $raw = $_GET['dominio'] ?? $_GET['nombre'] ?? '';
        $domain = is_string($raw) ? strtolower(sanitize_text_field(wp_unslash($raw))) : '';

        return $this->plugin->templates()->render('domain-checkout', [
            'domain' => strlen($domain) <= 253 && strpos($domain, '.') !== false ? $domain : '',
            'currency' => $this->oneOf('moneda', strtoupper($atts['moneda']), ['PEN', 'USD']),
            'action' => rest_url('hub-connector/v1/checkout/domain'),
            'nonce' => wp_create_nonce('hub_connector_checkout'),
            'terms_url' => $atts['url_condiciones'] !== '' ? $atts['url_condiciones'] : home_url('/terminos-y-condiciones/'),
            'search_url' => $atts['url_buscar'] !== '' ? $atts['url_buscar'] : home_url('/dominios/'),
            'doc_types' => ['dni' => __('DNI', 'hub-connector'), 'ruc' => __('RUC', 'hub-connector'), 'ce' => __('Carné de extranjería', 'hub-connector'), 'passport' => __('Pasaporte', 'hub-connector')],
        ]);
    }
}
