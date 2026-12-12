<?php

namespace HubConnector\Shortcodes;

use HubConnector\Api\Endpoints;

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
        $addons = [];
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
                    'amount_minor' => $amount,
                    'symbol' => $symbol,
                    'cycle_label' => (string) ($plan['cycle_label'] ?? ''),
                    'tax_included' => ! empty($price['tax_included']),
                ];
                $addons = $this->loadAddons($id, $currency, $symbol);
            }
        }

        return $this->plugin->templates()->render('checkout', [
            'plan_id' => self::isUuid($id) ? $id : '',
            'currency' => $summary['currency'] ?? ($moneda !== '' ? $moneda : 'PEN'),
            'summary' => $summary,
            'found' => is_array($plan) && $summary !== null,
            'action' => rest_url('hub-connector/v1/checkout'),
            'coupon_endpoint' => rest_url('hub-connector/v1/checkout/coupon'),
            'nonce' => wp_create_nonce('hub_connector_checkout'),
            'domain_endpoint' => rest_url('hub-connector/v1/domains/availability'),
            'domain_nonce' => wp_create_nonce('hub_connector_domains'),
            'plans_url' => home_url('/hosting'),
            'thanks_url' => home_url('/gracias'),
            'addons' => $addons,
            'doc_types' => [
                'dni' => __('DNI', 'hub-connector'),
                'ruc' => __('RUC', 'hub-connector'),
                'ce' => __('Carné de extranjería', 'hub-connector'),
                'passport' => __('Pasaporte', 'hub-connector'),
            ],
        ]);
    }

    /**
     * Complementos vendibles en línea del plan, para ofrecerlos como extras. Precio del
     * servidor (con IGV incluido). Si no hay o falla la consulta, devuelve [] (sin extras).
     *
     * @return list<array{id: string, name: string, required: bool, price_minor: int, price_label: string}>
     */
    private function loadAddons(string $planId, string $currency, string $symbol): array
    {
        $result = $this->plugin->cache()->fetch(
            Endpoints::CHECKOUT_ADDONS,
            ['plan_id' => $planId, 'currency' => $currency],
            'checkout-addons',
            static fn ($data): array => [$planId, $currency]
        );
        if (! is_array($result['data'] ?? null)) {
            return [];
        }
        $out = [];
        foreach ($result['data'] as $a) {
            if (! is_array($a) || empty($a['addon_product_id']) || empty($a['name'])) {
                continue;
            }
            $amount = isset($a['price']['amount_minor']) ? (int) $a['price']['amount_minor'] : 0;
            $out[] = [
                'id' => (string) $a['addon_product_id'],
                'name' => (string) $a['name'],
                'required' => ! empty($a['is_required']),
                'price_minor' => $amount,
                'price_label' => $symbol . ' ' . number_format($amount / 100, 2),
            ];
        }

        return $out;
    }
}
