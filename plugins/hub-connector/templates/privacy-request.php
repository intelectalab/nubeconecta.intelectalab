<?php
/**
 * Formulario público de solicitud de datos personales (ARCO, Ley 29733) de
 * [hub_datos_personales]. Sobreescribible en <tema>/hub-connector/privacy-request.php.
 * El envío es solo por la ruta de reenvío (data-hub-privacy + JS); sin JS no se envía nada.
 *
 * @var array $data action, nonce, request_types, doc_types
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="hub-connector hub-privacy">
    <form class="hub-privacy__form" novalidate
          data-hub-privacy
          data-action="<?php echo esc_url($data['action']); ?>"
          data-nonce="<?php echo esc_attr($data['nonce']); ?>">
        <div class="hub-form__summary" role="alert" tabindex="-1" hidden></div>
        <div class="hub-privacy__done" data-privacy-done role="status" aria-live="polite" hidden></div>

        <div class="hub-privacy__fields">
            <p class="hub-form__field">
                <label for="hub-pr-type"><?php echo esc_html__('¿Qué deseas solicitar?', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                <select id="hub-pr-type" name="request_type" required aria-required="true">
                    <?php foreach ($data['request_types'] as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="hub-form__error" data-error="request_type"></span>
            </p>
            <p class="hub-form__field">
                <label for="hub-pr-name"><?php echo esc_html__('Nombre completo', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                <input type="text" id="hub-pr-name" name="requester_name" autocomplete="name" required aria-required="true" maxlength="255">
                <span class="hub-form__error" data-error="requester_name"></span>
            </p>
            <p class="hub-form__field">
                <label for="hub-pr-email"><?php echo esc_html__('Correo electrónico', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                <input type="email" id="hub-pr-email" name="requester_email" autocomplete="email" required aria-required="true" maxlength="255">
                <span class="hub-form__error" data-error="requester_email"></span>
            </p>
            <div class="hub-privacy__doc">
                <p class="hub-form__field">
                    <label for="hub-pr-doctype"><?php echo esc_html__('Documento', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                    <select id="hub-pr-doctype" name="requester_document_type" required aria-required="true">
                        <?php foreach ($data['doc_types'] as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="hub-form__error" data-error="requester_document_type"></span>
                </p>
                <p class="hub-form__field">
                    <label for="hub-pr-docnum"><?php echo esc_html__('Número de documento', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="hub-pr-docnum" name="requester_document_number" inputmode="numeric" required aria-required="true" maxlength="40">
                    <span class="hub-form__error" data-error="requester_document_number"></span>
                </p>
            </div>
            <p class="hub-form__field">
                <label for="hub-pr-detail"><?php echo esc_html__('Detalle de tu solicitud', 'hub-connector'); ?> <span aria-hidden="true">*</span></label>
                <textarea id="hub-pr-detail" name="detail" rows="5" required aria-required="true" maxlength="5000"></textarea>
                <span class="hub-form__error" data-error="detail"></span>
            </p>
            <?php /* Campo trampa anti-bot: oculto a las personas, los bots lo rellenan. */ ?>
            <p class="hub-privacy__hp" aria-hidden="true" style="position:absolute;left:-9999px;" tabindex="-1">
                <label for="hub-pr-website"><?php echo esc_html__('No rellenes este campo', 'hub-connector'); ?></label>
                <input type="text" id="hub-pr-website" name="website" tabindex="-1" autocomplete="off">
            </p>

            <p class="hub-privacy__note"><?php echo esc_html__('Verificaremos tu identidad antes de atender la solicitud y te responderemos dentro del plazo legal.', 'hub-connector'); ?></p>
            <p class="hub-form__actions">
                <button type="submit" class="hub-button hub-privacy__send"><?php echo esc_html__('Enviar solicitud', 'hub-connector'); ?></button>
            </p>
            <p class="hub-form__status" role="status" aria-live="polite"></p>
        </div>
    </form>
</div>
