<?php
/**
 * Compra de un dominio ([hub_comprar_dominio]). Sobreescribible en
 * <tema>/hub-connector/domain-checkout.php. El envío es solo por la ruta de reenvío (necesita JS).
 *
 * @var array $data domain, currency, action, nonce, terms_url, search_url, doc_types
 */
if (!defined('ABSPATH')) {
    exit;
}
$field = static function (string $name, string $label, array $attrs = [], string $hint = ''): void {
    $attrs += ['type' => 'text', 'required' => true];
    $html = '';
    foreach ($attrs as $key => $value) {
        $html .= $value === true ? ' ' . $key : ' ' . $key . '="' . esc_attr($value) . '"';
    }
    printf(
        '<p class="hub-form__field" data-field="%1$s"><label for="hub-dc-%1$s">%2$s <span aria-hidden="true">*</span></label><input id="hub-dc-%1$s" name="%1$s"%3$s aria-describedby="hub-dc-%1$s-e">%4$s<span class="hub-form__error" id="hub-dc-%1$s-e" data-error="%1$s"></span></p>',
        esc_attr($name), esc_html($label), $html, $hint !== '' ? '<small>' . esc_html($hint) . '</small>' : ''
    );
};
?>
<div class="hub-connector hub-checkout">
<?php if ($data['domain'] === '') : ?>
    <div class="hub-checkout__empty">
        <h2><?php echo esc_html__('Primero elige tu dominio', 'hub-connector'); ?></h2>
        <p><a class="hub-button" href="<?php echo esc_url($data['search_url']); ?>"><?php echo esc_html__('Buscar un dominio', 'hub-connector'); ?></a></p>
    </div>
<?php else : ?>
    <div class="hub-checkout__grid">
        <aside class="hub-checkout__summary" aria-label="<?php echo esc_attr__('Resumen de tu compra', 'hub-connector'); ?>">
            <h2 class="hub-checkout__plan"><?php echo esc_html($data['domain']); ?></h2>
            <div data-hub-quote role="status" aria-live="polite"><p><?php echo esc_html__('Comprobando disponibilidad y precio…', 'hub-connector'); ?></p></div>
            <p><a href="<?php echo esc_url($data['search_url']); ?>"><?php echo esc_html__('Buscar otro dominio', 'hub-connector'); ?></a></p>
        </aside>
        <form class="hub-checkout__form" novalidate data-hub-domain-checkout data-action="<?php echo esc_url($data['action']); ?>" data-nonce="<?php echo esc_attr($data['nonce']); ?>">
            <input type="hidden" name="domain" value="<?php echo esc_attr($data['domain']); ?>">
            <input type="hidden" name="currency" value="<?php echo esc_attr($data['currency']); ?>">
            <div class="hub-checkout__doc">
                <p class="hub-form__field">
                    <label for="hub-dc-doc_type"><?php echo esc_html__('Documento', 'hub-connector'); ?></label>
                    <select id="hub-dc-doc_type" name="doc_type">
                        <?php foreach ($data['doc_types'] as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?>
                    </select>
                    <span class="hub-form__error" data-error="doc_type"></span>
                </p>
                <?php $field('doc_number', __('Número de documento', 'hub-connector'), ['maxlength' => 30, 'autocomplete' => 'off']); ?>
            </div>
            <?php
            $field('name', __('Nombre completo o razón social', 'hub-connector'), ['maxlength' => 200, 'autocomplete' => 'name'], __('El dominio quedará registrado a este nombre.', 'hub-connector'));
            $field('holder_name', __('Persona de contacto', 'hub-connector'), ['maxlength' => 200], __('Nombre y apellido de quien representa a la empresa.', 'hub-connector'));
            $field('email', __('Correo electrónico', 'hub-connector'), ['type' => 'email', 'maxlength' => 255, 'autocomplete' => 'email'], __('Revísalo bien: aquí llegarán los avisos del dominio.', 'hub-connector'));
            $field('phone', __('Teléfono con código de país', 'hub-connector'), ['type' => 'tel', 'maxlength' => 25, 'autocomplete' => 'tel', 'placeholder' => '+51 999888777']);
            $field('address', __('Dirección', 'hub-connector'), ['maxlength' => 200, 'autocomplete' => 'street-address']);
            ?>
            <div class="hub-checkout__doc">
                <?php
                $field('city', __('Ciudad', 'hub-connector'), ['maxlength' => 100, 'autocomplete' => 'address-level2']);
                $field('state', __('Departamento o región', 'hub-connector'), ['maxlength' => 100, 'autocomplete' => 'address-level1']);
                ?>
            </div>
            <div class="hub-checkout__doc">
                <?php
                $field('postal_code', __('Código postal', 'hub-connector'), ['maxlength' => 20, 'autocomplete' => 'postal-code', 'placeholder' => '15001']);
                $field('country', __('País (2 letras)', 'hub-connector'), ['maxlength' => 2, 'autocomplete' => 'country', 'value' => 'PE']);
                ?>
            </div>
            <p class="hub-form__field">
                <label><input type="checkbox" name="accept_terms" value="1"> <?php echo esc_html__('Acepto las', 'hub-connector'); ?> <a href="<?php echo esc_url($data['terms_url']); ?>" target="_blank" rel="noopener"><?php echo esc_html__('condiciones', 'hub-connector'); ?></a> <?php echo esc_html__('y que mis datos se envíen al registrador para poner el dominio a mi nombre.', 'hub-connector'); ?></label>
                <span class="hub-form__error" data-error="accept_terms"></span>
            </p>
            <span class="hub-form__error" data-error="domain"></span>
            <p class="hub-form__actions"><button type="submit" class="hub-button hub-checkout__pay" disabled><?php echo esc_html__('Pagar con Mercado Pago', 'hub-connector'); ?></button></p>
            <p class="hub-form__status" role="status" aria-live="polite"></p>
        </form>
    </div>
<?php endif; ?>
</div>
