<?php

namespace HubConnector\Shortcodes;

/**
 * [hub_datos_personales]: formulario público para que el titular presente una
 * solicitud sobre sus datos personales (ARCO, Ley 29733). Al enviar, el navegador
 * llama al relay del plugin, que reenvía al sistema y devuelve la constancia con
 * el código de seguimiento. No guarda nada en WordPress.
 */
class DatosPersonalesShortcode extends AbstractShortcode
{
    public function tag(): string
    {
        return 'hub_datos_personales';
    }

    /** @return array<string, string> */
    protected function defaults(): array
    {
        return [];
    }

    /** @param array<string, string> $atts */
    protected function render(array $atts): string
    {
        return $this->plugin->templates()->render('privacy-request', [
            'action' => rest_url('hub-connector/v1/privacy-request'),
            'nonce' => wp_create_nonce('hub_connector_privacy'),
            'request_types' => [
                'access' => __('Acceder a mis datos', 'hub-connector'),
                'rectification' => __('Rectificar mis datos', 'hub-connector'),
                'cancellation' => __('Cancelar / eliminar mis datos', 'hub-connector'),
                'opposition' => __('Oponerme al tratamiento', 'hub-connector'),
            ],
            'doc_types' => [
                'dni' => __('DNI', 'hub-connector'),
                'ce' => __('Carné de extranjería', 'hub-connector'),
                'passport' => __('Pasaporte', 'hub-connector'),
                'ruc' => __('RUC', 'hub-connector'),
            ],
        ]);
    }
}
