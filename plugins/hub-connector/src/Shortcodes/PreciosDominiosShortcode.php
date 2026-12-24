<?php

namespace HubConnector\Shortcodes;

use HubConnector\Api\Endpoints;
use HubConnector\Plugin;

/**
 * [hub_precios_dominios extensiones=".pe,.com.pe,.com" moneda="" titulo="" vista="tabla|franja" max=""] (wpListDomainPrices).
 * vista="franja" pinta una línea compacta con el precio de registro por año de cada extensión
 * (p. ej. en el hero de Inicio) y max limita cuántas extensiones se muestran.
 * vista="buscador" pinta un buscador (GET a /dominios/?q=) con las extensiones como chips; con
 * resultados="si" lee ?q= y muestra el nombre buscado con el precio de cada extensión; el
 * navegador consulta la disponibilidad real (ruta REST del plugin, D-35) y muestra Disponible,
 * Registrado o No pudimos verificar. Sin JavaScript quedan los precios y un botón a cotización.
 * También responde como [hub_dominios] (nombre de docs/13 §8). Tabla de registro,
 * renovación y transferencia por extensión, en todas las monedas de la marca.
 */
class PreciosDominiosShortcode extends AbstractShortcode
{
    public function __construct(Plugin $plugin, private string $tag = 'hub_precios_dominios')
    {
        parent::__construct($plugin);
    }

    public function tag(): string
    {
        return $this->tag;
    }

    protected function defaults(): array
    {
        return ['extensiones' => '', 'moneda' => '', 'titulo' => '', 'vista' => 'tabla', 'max' => '', 'resultados' => 'no'];
    }

    protected function render(array $atts): string
    {
        $tlds = [];
        foreach ($atts['extensiones'] === '' ? [] : explode(',', $atts['extensiones']) as $item) {
            $tld = ltrim(trim($item), '.');
            if ($tld === '') {
                continue;
            }
            if (!preg_match('/^[a-z0-9-]{1,30}(\.[a-z0-9-]{1,30}){0,2}$/', $tld)) {
                throw new InvalidAttribute(sprintf(__('Valor no válido en el atributo %1$s: "%2$s".', 'hub-connector'), 'extensiones', $item));
            }
            $tlds[] = $tld;
        }
        $currencies = $this->currencies($atts['moneda']);
        $view = $this->oneOf('vista', $atts['vista'], ['tabla', 'franja', 'buscador']);
        $withResults = $this->oneOf('resultados', $atts['resultados'], ['si', 'no']) === 'si';
        if ($atts['max'] !== '' && !preg_match('/^[1-9][0-9]?$/', $atts['max'])) {
            throw new InvalidAttribute(sprintf(__('Valor no válido en el atributo %1$s: "%2$s".', 'hub-connector'), 'max', $atts['max']));
        }
        $max = $atts['max'] === '' ? 0 : (int) $atts['max'];

        $rows = [];
        foreach ($currencies as $currency) {
            $tags = static fn ($data) => array_values(array_filter(array_map(static fn ($r) => is_array($r) ? (string) ($r['tld'] ?? '') : '', is_array($data) ? $data : []), 'strlen'));
            $result = $this->plugin->cache()->fetch(Endpoints::DOMAIN_PRICES, ['tlds' => implode(',', $tlds), 'currency' => $currency], 'domain_prices', $tags);
            if (!is_array($result['data'])) {
                return $this->unavailable($result, 'precios de dominios');
            }
            foreach ($result['data'] as $row) {
                if (!is_array($row) || !is_string($row['tld'] ?? null)) {
                    continue;
                }
                $rows[$row['tld']] ??= ['tld' => $row['tld'], 'name' => '.' . $row['tld'], 'featured' => !empty($row['featured']), 'prices' => []];
                $rows[$row['tld']]['prices'][$currency] = [
                    'register' => self::money($currency, $row['register_total_minor'] ?? $row['register_minor'] ?? null),
                    'renew' => self::money($currency, $row['renew_total_minor'] ?? $row['renew_minor'] ?? null),
                    'transfer' => self::money($currency, $row['transfer_total_minor'] ?? $row['transfer_minor'] ?? null),
                ];
            }
        }
        if ($rows === []) {
            return $this->editorNotice(__('No hay extensiones de dominio vendibles para estos atributos.', 'hub-connector'));
        }
        if ($tlds !== []) {
            // Respeta el orden pedido en extensiones (.pe primero, etc.).
            $order = array_flip(array_map('strtolower', $tlds));
            uksort($rows, static fn ($a, $b) => ($order[strtolower((string) $a)] ?? PHP_INT_MAX) <=> ($order[strtolower((string) $b)] ?? PHP_INT_MAX));
        }
        $all = array_values($rows);
        if ($max > 0) {
            $rows = array_slice($rows, 0, $max, true);
        }
        if ($view === 'buscador') {
            $raw = $withResults && isset($_GET['q']) && is_string($_GET['q']) ? (function_exists('wp_unslash') ? wp_unslash($_GET['q']) : $_GET['q']) : '';
            $name = self::domainName($raw);

            return $this->plugin->templates()->render('domain-search', [
                'action' => home_url('/dominios/'),
                'query' => $name,
                'searched' => $withResults && trim($raw) !== '',
                'quote_url' => $name === '' ? '' : add_query_arg(['plan' => 'dominio', 'nombre' => rawurlencode($name), 'accion' => 'consultar'], home_url('/cotizacion/')),
                'quote_base' => home_url('/cotizacion/'),
                'contact_base' => home_url('/contacto/'),
                'endpoint' => rest_url('hub-connector/v1/domains/availability'),
                'nonce' => wp_create_nonce('hub_connector_domains'),
                'chips' => $max > 0 && !($withResults && trim($raw) !== '') ? array_values($rows) : [],
                'rows' => $all,
                'visible_currency' => $this->visibleCurrency($currencies),
            ]);
        }
        if ($view === 'franja') {
            return $this->plugin->templates()->render('domain-strip', [
                'caption' => $atts['titulo'] !== '' ? ucfirst(sanitize_text_field($atts['titulo'])) : __('Registro de dominio por año', 'hub-connector'),
                'rows' => array_values($rows),
                'visible_currency' => $this->visibleCurrency($currencies),
            ]);
        }

        return $this->plugin->templates()->render('domain-prices', [
            'caption' => $atts['titulo'] !== '' ? ucfirst(sanitize_text_field($atts['titulo'])) : __('Precios de dominios por año', 'hub-connector'),
            'rows' => array_values($rows),
            'currencies' => $currencies,
            'visible_currency' => $this->visibleCurrency($currencies),
        ]);
    }

    /**
     * Nombre de dominio buscado («Mi Empresa.pe», «https://www.miempresa.com») → «miempresa»:
     * minúsculas, sin acentos, solo letras, números y guiones, sin la extensión.
     */
    public static function domainName(string $raw): string
    {
        $q = strtolower(trim($raw));
        if (function_exists('remove_accents')) {
            $q = remove_accents($q);
        }
        $q = (string) preg_replace('#^[a-z]+://#', '', $q);
        $q = (string) preg_replace('#^www\.#', '', $q);
        $q = explode('.', explode('/', $q)[0])[0];
        $q = (string) preg_replace('/[^a-z0-9-]/', '', $q);
        $q = trim(substr($q, 0, 63), '-');

        return $q;
    }

    /** @return array{amount:string, symbol:string, currency_text:string}|null */
    private static function money(string $currency, mixed $minor): ?array
    {
        if (!is_numeric($minor)) {
            return null;
        }
        $price = self::price($currency, (int) $minor, 0);

        return ['amount' => $price['amount'], 'symbol' => $price['symbol'], 'currency_text' => $price['currency_text']];
    }
}
