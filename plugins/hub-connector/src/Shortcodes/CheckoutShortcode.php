<?php

namespace HubConnector\Shortcodes;

/**
 * [hub_checkout]: página de compra directa (autoservicio). Lee ?plan=<uuid> de la
 * URL, muestra un resumen del plan y un formulario mínimo (nombre, correo, documento,
 * dominio). Al enviar, el navegador llama al relay del plugin, que reenvía al sistema
 * y devuelve la URL de pago de Mercado Pago. El precio lo pone SIEMPRE el sistema.
 */
class CheckoutShortcode extends PlanShortcode
{
    public function tag(): string
    {
        return 'hub_checkout';
    }

    protected function defaults(): array
    {
        return ['moneda' => ''];
    }

    protected function render(array $atts): string
    {
        $id = isset($_GET['plan']) ? sanitize_text_field((string) wp_unslash($_GET['plan'])) : '';
        $moneda = '';
        if (isset($_GET['moneda']) && in_array(strtoupper((string) wp_unslash($_GET['moneda'])), ['PEN', 'USD'], true)) {
            $moneda = strtoupper((string) wp_unslash($_GET['moneda']));
        }

        $plan = null;
        $summary = null;
        if (self::isUuid($id)) {
            $prices = null;
            $result = null;
            $plan = $this->loadPlan($id, $moneda, $prices, $result);
            if (is_array($plan)) {
                $currency = $moneda !== '' ? $moneda : (string) ($plan['price']['currency'] ?? 'PEN');
                $price = is_array($plan['price'] ?? null) ? $plan['price'] : [];
                $amount = isset($price['amount_minor']) ? (int) $price['amount_minor'] : 0;
                $symbol = $currency === 'USD' ? 'US$' : 'S/';
                $summary = [
                    'name' => (string) ($plan['name'] ?? ''),
                    'tagline' => (string) ($plan['tagline'] ?? ''),
                    'currency' => $currency,
                    'price' => $symbol . ' ' . number_format($amount / 100, 2),
                    'cycle_label' => (string) ($plan['cycle_label'] ?? ''),
                    'tax_included' => ! empty($price['tax_included']),
                ];
            }
        }

        return $this->plugin->templates()->render('checkout', [
            'plan_id' => self::isUuid($id) ? $id : '',
            'currency' => $summary['currency'] ?? ($moneda !== '' ? $moneda : 'PEN'),
            'summary' => $summary,
            'found' => is_array($plan) && $summary !== null,
            'action' => rest_url('hub-connector/v1/checkout'),
            'nonce' => wp_create_nonce('hub_connector_checkout'),
            'plans_url' => home_url('/hosting'),
            'thanks_url' => home_url('/gracias'),
            'doc_types' => [
                'dni' => __('DNI', 'hub-connector'),
                'ruc' => __('RUC', 'hub-connector'),
                'ce' => __('Carné de extranjería', 'hub-connector'),
                'passport' => __('Pasaporte', 'hub-connector'),
            ],
        ]);
    }
}
