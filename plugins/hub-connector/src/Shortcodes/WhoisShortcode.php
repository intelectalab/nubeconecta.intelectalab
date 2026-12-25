<?php

namespace HubConnector\Shortcodes;

/**
 * [hub_whois extensiones=".pe,.com.pe,.com" sugerencias="si" mostrar_whois="si" moneda="PEN" titulo="" url_compra="" url_traslado=""]
 * Buscador propio de dominios: dice si está libre, cuánto cuesta y, si está ocupado, los datos
 * públicos del registro y otras opciones libres. «Adquirir dominio» lleva a url_compra (por
 * defecto /cotizacion/) con ?plan=dominio&nombre=<dominio>&accion=registrar. La consulta la hace el
 * navegador por la ruta REST del plugin; la página sigue siendo cacheable y no se guarda nada.
 */
final class WhoisShortcode extends AbstractShortcode
{
    public function tag(): string
    {
        return 'hub_whois';
    }

    protected function defaults(): array
    {
        return ['extensiones' => '', 'sugerencias' => 'si', 'mostrar_whois' => 'si', 'moneda' => 'PEN', 'titulo' => '', 'url_compra' => '', 'url_traslado' => ''];
    }

    protected function render(array $atts): string
    {
        $tlds = [];
        foreach ($atts['extensiones'] === '' ? [] : explode(',', $atts['extensiones']) as $item) {
            $tld = strtolower(ltrim(trim($item), '.'));
            if ($tld === '') {
                continue;
            }
            if (!preg_match('/^[a-z0-9-]{1,30}(\.[a-z0-9-]{1,30}){0,2}$/', $tld)) {
                throw new InvalidAttribute(sprintf(__('Valor no válido en el atributo %1$s: "%2$s".', 'hub-connector'), 'extensiones', $item));
            }
            $tlds[] = $tld;
        }

        return $this->plugin->templates()->render('whois', [
            'title' => $atts['titulo'] !== '' ? sanitize_text_field($atts['titulo']) : __('Busca tu dominio', 'hub-connector'),
            'tlds' => implode(',', array_slice(array_unique($tlds), 0, 7)),
            'suggestions' => $this->oneOf('sugerencias', $atts['sugerencias'], ['si', 'no']) === 'si' ? '1' : '0',
            'whois' => $this->oneOf('mostrar_whois', $atts['mostrar_whois'], ['si', 'no']) === 'si' ? '1' : '0',
            'currency' => $this->oneOf('moneda', strtoupper($atts['moneda']), ['PEN', 'USD']),
            'endpoint' => rest_url('hub-connector/v1/whois'),
            'nonce' => wp_create_nonce('hub_connector_domains'),
            'buy_url' => $atts['url_compra'] !== '' ? $atts['url_compra'] : home_url('/cotizacion/'),
            'transfer_url' => $atts['url_traslado'] !== '' ? $atts['url_traslado'] : home_url('/contacto/'),
        ]);
    }
}
