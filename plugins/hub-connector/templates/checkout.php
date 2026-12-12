<?php
/**
 * Página de compra directa de [hub_checkout]. Sobreescribible en
 * <tema>/hub-connector/checkout.php. El envío es solo por la ruta de reenvío
 * (data-hub-checkout + JS); sin JS no se envía nada.
 *
 * @var array $data plan_id, currency, summary, found, action, nonce, plans_url,
 *                  thanks_url, doc_types
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="hub-connector hub-checkout">
<?php if (empty($data['found'])) : ?>
    <div class="hub-checkout__empty">
        <h2><?php echo esc_html__('Elige un plan para continuar', 'hub-connector'); ?></h2>
        <p><?php echo esc_html__('No encontramos el plan. Vuelve a los planes y pulsa “Contratar”.', 'hub-connector'); ?></p>
        <p><a class="hub-button" href="<?php echo esc_url($data['plans_url']); ?>"><?php echo esc_html__('Ver planes', 'hub-connector'); ?></a></p>
    </div>
<?php else : $s = $data['summary']; ?>
    <div class="hub-checkout__grid">
        <aside class="hub-checkout__summary" aria-label="<?php echo esc_attr__('Resumen de tu compra', 'hub-connector'); ?>">
            <h2 class="hub-checkout__plan"><?php echo esc_html($s['name']); ?></h2>
            <?php if ($s['tagline'] !== '') : ?><p class="hub-checkout__tagline"><?php echo esc_html($s['tagline']); ?></p><?php endif; ?>
            <p class="hub-checkout__price"><strong><?php echo esc_html($s['price']); ?></strong> <span><?php echo esc_html($s['cycle_label']); ?></span></p>
            <p class="hub-checkout__discount" data-coupon-line hidden></p>
            <?php if (! empty($s['tax_included'])) : ?><p class="hub-checkout__tax"><?php echo esc_html__('Precio con IGV incluido.', 'hub-connector'); ?></p><?php endif; ?>
            <p class="hub-checkout__note"><?php echo esc_html__('Pagas el primer periodo ahora con Mercado Pago. Te enviaremos tus accesos por correo.', 'hub-connector'); ?></p>
        </aside>

        <form class="hub-checkout__form" novalidate
              data-hub-checkout
              data-action="<?php echo esc_url($data['action']); ?>"
              data-nonce="<?php echo esc_attr($data['nonce']); ?>"
              data-thanks="<?php echo esc_url($data['thanks_url']); ?>"
              data-coupon-endpoint="<?php echo esc_url($data['coupon_endpoint']); ?>"
              data-domain-endpoint="<?php echo esc_url($data['domain_endpoint']); ?>"
              data-domain-nonce="<?php echo esc_attr($data['domain_nonce']); ?>"
              data-plan-minor="<?php echo esc_attr((string) ($s['amount_minor'] ?? 0)); ?>"
              data-symbol="<?php echo esc_attr((string) ($s['symbol'] ?? 'S/')); ?>">
            <div class="hub-form__summary" role="alert" tabindex="-1" hidden></div>
            <input type="hidden" name="plan_id" value="<?php echo esc_attr($data['plan_id']); ?>">
            <input type="hidden" name="currency" value="<?php echo esc_attr($data['currency']); ?>">

            <p class="hub-form__field">
                <label for="hub-co-name"><?php echo esc_html__('Nombre o razón social', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                <input type="text" id="hub-co-name" name="name" autocomplete="name" required aria-required="true" maxlength="300">
                <span class="hub-form__error" data-error="name"></span>
            </p>
            <p class="hub-form__field">
                <label for="hub-co-email"><?php echo esc_html__('Correo electrónico', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                <input type="email" id="hub-co-email" name="email" autocomplete="email" required aria-required="true" maxlength="255">
                <span class="hub-form__error" data-error="email"></span>
            </p>
            <div class="hub-checkout__doc">
                <p class="hub-form__field">
                    <label for="hub-co-doctype"><?php echo esc_html__('Documento', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                    <select id="hub-co-doctype" name="doc_type" required aria-required="true">
                        <?php foreach ($data['doc_types'] as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hub-form__error" data-error="doc_type"></span>
                </p>
                <p class="hub-form__field">
                    <label for="hub-co-docnum"><?php echo esc_html__('Número de documento', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="hub-co-docnum" name="doc_number" inputmode="numeric" required aria-required="true" maxlength="30">
                    <span class="hub-form__error" data-error="doc_number"></span>
                </p>
            </div>
            <p class="hub-form__field">
                <label for="hub-co-domain"><?php echo esc_html__('Dominio que quieres (opcional)', 'hub-connector'); ?></label>
                <input type="text" id="hub-co-domain" name="domain" placeholder="miempresa.pe" maxlength="253"
                       autocomplete="off" autocapitalize="off" spellcheck="false"
                       aria-describedby="hub-co-domain-state">
                <span class="hub-checkout__domain-state" id="hub-co-domain-state" data-domain-state role="status" aria-live="polite"></span>
                <span class="hub-form__error" data-error="domain"></span>
            </p>

            <div class="hub-form__field hub-checkout__coupon">
                <label for="hub-co-coupon"><?php echo esc_html__('¿Tienes un cupón? (opcional)', 'hub-connector'); ?></label>
                <span class="hub-checkout__coupon-row">
                    <input type="text" id="hub-co-coupon" name="coupon_code" placeholder="<?php echo esc_attr__('Código de descuento', 'hub-connector'); ?>"
                           autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="64">
                    <button type="button" class="hub-button hub-button--ghost" data-coupon-apply><?php echo esc_html__('Aplicar', 'hub-connector'); ?></button>
                </span>
                <span class="hub-form__error" data-error="coupon_code"></span>
                <span class="hub-checkout__coupon-ok" data-coupon-ok role="status" aria-live="polite" hidden></span>
            </div>

            <?php if (! empty($data['addons'])) : ?>
            <fieldset class="hub-checkout__addons">
                <legend><?php echo esc_html__('Servicios adicionales', 'hub-connector'); ?></legend>
                <?php foreach ($data['addons'] as $addon) : ?>
                    <?php if (! empty($addon['required'])) : ?>
                    <label class="hub-checkout__addon hub-checkout__addon--required">
                        <input type="checkbox" checked disabled>
                        <input type="hidden" name="addons[]" value="<?php echo esc_attr($addon['id']); ?>" data-addon-price="<?php echo esc_attr((string) $addon['price_minor']); ?>">
                        <span class="hub-checkout__addon-name"><?php echo esc_html($addon['name']); ?></span>
                        <span class="hub-checkout__addon-price"><?php echo esc_html($addon['price_label']); ?> · <?php echo esc_html__('incluido', 'hub-connector'); ?></span>
                    </label>
                    <?php else : ?>
                    <label class="hub-checkout__addon">
                        <input type="checkbox" name="addons[]" value="<?php echo esc_attr($addon['id']); ?>" data-addon-price="<?php echo esc_attr((string) $addon['price_minor']); ?>">
                        <span class="hub-checkout__addon-name"><?php echo esc_html($addon['name']); ?></span>
                        <span class="hub-checkout__addon-price">+ <?php echo esc_html($addon['price_label']); ?></span>
                    </label>
                    <?php endif; ?>
                <?php endforeach; ?>
                <p class="hub-checkout__total" data-checkout-total hidden></p>
            </fieldset>
            <?php endif; ?>

            <p class="hub-form__actions">
                <button type="submit" class="hub-button hub-checkout__pay"><?php echo esc_html__('Pagar con Mercado Pago', 'hub-connector'); ?></button>
            </p>
            <p class="hub-form__status" role="status" aria-live="polite"></p>
        </form>
    </div>
<?php endif; ?>
</div>
