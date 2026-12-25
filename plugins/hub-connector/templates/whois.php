<?php
/**
 * Buscador de [hub_whois]. Sobreescribible en <tema>/hub-connector/whois.php. Los resultados los
 * pinta hub-connector.js; sin JavaScript el formulario lleva a la página de compra o consulta.
 *
 * @var array $data title, tlds, suggestions, whois, currency, endpoint, nonce, buy_url, transfer_url
 */
if (!defined('ABSPATH')) {
    exit;
}
$uid = wp_unique_id('hubw-');
?>
<div class="hub-connector hub-dsearch hub-whois" data-hub-whois data-endpoint="<?php echo esc_url($data['endpoint']); ?>" data-nonce="<?php echo esc_attr($data['nonce']); ?>" data-tlds="<?php echo esc_attr($data['tlds']); ?>" data-suggestions="<?php echo esc_attr($data['suggestions']); ?>" data-whois="<?php echo esc_attr($data['whois']); ?>" data-currency="<?php echo esc_attr($data['currency']); ?>" data-buy="<?php echo esc_url($data['buy_url']); ?>" data-transfer="<?php echo esc_url($data['transfer_url']); ?>">
    <form class="hub-dsearch__form" role="search" method="get" action="<?php echo esc_url($data['buy_url']); ?>">
        <input type="hidden" name="plan" value="dominio">
        <input type="hidden" name="accion" value="consultar">
        <label class="hub-dsearch__label" for="<?php echo esc_attr($uid); ?>"><?php echo esc_html($data['title']); ?></label>
        <div class="hub-dsearch__row">
            <input class="hub-dsearch__input" id="<?php echo esc_attr($uid); ?>" type="text" name="nombre" placeholder="<?php echo esc_attr__('tuempresa o tuempresa.pe', 'hub-connector'); ?>" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="253" required>
            <button class="hub-button hub-dsearch__submit" type="submit"><?php echo esc_html__('Buscar', 'hub-connector'); ?></button>
        </div>
    </form>
    <div class="hub-dsearch__results">
        <p class="hub-dsearch__status" role="status" aria-live="polite" data-hub-live></p>
        <div data-hub-out></div>
    </div>
</div>
