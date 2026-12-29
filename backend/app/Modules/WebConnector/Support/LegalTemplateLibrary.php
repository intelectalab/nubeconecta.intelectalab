<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Support;

/**
 * Plantillas editables de documentos legales (historia 557). Dan al inquilino un punto de
 * partida claro para sus términos, privacidad y reembolsos; NO son asesoría legal y deben
 * revisarse antes de publicar. No contienen valores de negocio (plazos, porcentajes): van
 * como marcadores entre corchetes [así] para que el inquilino los complete. La razón social
 * y el RUC se prerrellenan si el inquilino ya tiene su entidad legal.
 */
final class LegalTemplateLibrary
{
    /** Tipos de documento con plantilla disponible, en el orden en que se ofrecen. */
    public const KINDS = ['terms', 'privacy', 'refunds'];

    /** @return array{title: string, slug: string, version_label: string, body: string} */
    public static function for(string $kind, ?string $legalName, ?string $taxId): array
    {
        $holder = $legalName !== null && $legalName !== '' ? e($legalName) : '[Razón social]';
        $ruc = $taxId !== null && $taxId !== '' ? e($taxId) : '[RUC]';

        return match ($kind) {
            'privacy' => [
                'title' => 'Política de privacidad',
                'slug' => 'politica-de-privacidad',
                'version_label' => 'plantilla',
                'body' => self::notice().self::privacy($holder, $ruc),
            ],
            'refunds' => [
                'title' => 'Política de reembolsos',
                'slug' => 'politica-de-reembolsos',
                'version_label' => 'plantilla',
                'body' => self::notice().self::refunds($holder),
            ],
            default => [
                'title' => 'Términos y condiciones',
                'slug' => 'terminos-y-condiciones',
                'version_label' => 'plantilla',
                'body' => self::notice().self::terms($holder, $ruc),
            ],
        };
    }

    private static function notice(): string
    {
        return '<p><strong>Plantilla de referencia.</strong> Este texto es un punto de partida '
            .'editable y <strong>no constituye asesoría legal</strong>. Revísalo con tu asesoría '
            .'legal y completa los datos entre corchetes antes de publicarlo.</p><hr>';
    }

    private static function terms(string $holder, string $ruc): string
    {
        return '<h2>1. Titular del servicio</h2>'
            ."<p>Este sitio y los servicios ofrecidos pertenecen a {$holder}, con RUC {$ruc} "
            .'(en adelante, «la empresa»).</p>'
            .'<h2>2. Objeto</h2>'
            .'<p>Estos términos regulan la contratación de los servicios publicados en el sitio. '
            .'Al contratar, el cliente declara haberlos leído y aceptado.</p>'
            .'<h2>3. Precios y pagos</h2>'
            .'<p>Los precios se muestran en [moneda] e incluyen los impuestos de ley. El servicio '
            .'se activa una vez confirmado el pago.</p>'
            .'<h2>4. Vigencia y renovación</h2>'
            .'<p>Los servicios se contratan por el periodo de [periodo] y se renuevan según lo '
            .'indicado al momento de la compra. El cliente puede cancelar la renovación con '
            .'[plazo] de anticipación.</p>'
            .'<h2>5. Obligaciones del cliente</h2>'
            .'<ul><li>Proporcionar datos veraces y mantenerlos actualizados.</li>'
            .'<li>Usar los servicios conforme a la ley y a estos términos.</li>'
            .'<li>Resguardar sus credenciales de acceso.</li></ul>'
            .'<h2>6. Soporte</h2>'
            .'<p>La empresa brinda soporte por [canales de soporte] en el horario de [horario].</p>'
            .'<h2>7. Limitación de responsabilidad</h2>'
            .'<p>[Describe aquí los límites de responsabilidad aplicables a tu servicio.]</p>'
            .'<h2>8. Protección de datos</h2>'
            .'<p>El tratamiento de datos personales se rige por la Política de privacidad, '
            .'conforme a la Ley N.º 29733 y su reglamento.</p>'
            .'<h2>9. Ley aplicable</h2>'
            .'<p>Estos términos se rigen por las leyes de la República del Perú. Cualquier '
            .'controversia se someterá a los jueces de [distrito judicial].</p>';
    }

    private static function privacy(string $holder, string $ruc): string
    {
        return '<h2>1. Responsable del tratamiento</h2>'
            ."<p>{$holder}, con RUC {$ruc}, es responsable del banco de datos personales de sus "
            .'clientes, conforme a la Ley N.º 29733, Ley de Protección de Datos Personales.</p>'
            .'<h2>2. Datos que recopilamos</h2>'
            .'<ul><li>Datos de identificación y contacto (nombre, documento, correo, teléfono).</li>'
            .'<li>Datos de facturación necesarios para emitir comprobantes.</li>'
            .'<li>Datos técnicos del servicio contratado.</li></ul>'
            .'<h2>3. Finalidad</h2>'
            .'<p>Usamos tus datos para prestar el servicio, facturar, dar soporte y cumplir '
            .'obligaciones legales. Conservamos los datos durante [plazo de conservación].</p>'
            .'<h2>4. Tus derechos (ARCO)</h2>'
            .'<p>Puedes ejercer tus derechos de acceso, rectificación, cancelación y oposición '
            .'escribiendo a [correo de contacto].</p>'
            .'<h2>5. Seguridad</h2>'
            .'<p>Aplicamos medidas técnicas y organizativas para proteger tus datos.</p>';
    }

    private static function refunds(string $holder): string
    {
        return '<h2>1. Alcance</h2>'
            ."<p>Esta política describe cómo {$holder} gestiona las solicitudes de reembolso, "
            .'conforme al Código de Protección y Defensa del Consumidor (Ley N.º 29571).</p>'
            .'<h2>2. Plazo para solicitar</h2>'
            .'<p>El cliente puede solicitar el reembolso dentro de [plazo] contado desde la '
            .'contratación, siempre que se cumplan las condiciones de esta política.</p>'
            .'<h2>3. Servicios no reembolsables</h2>'
            .'<p>[Indica aquí los servicios que, por su naturaleza, no admiten reembolso, como '
            .'dominios ya registrados.]</p>'
            .'<h2>4. Cómo solicitarlo</h2>'
            .'<p>Escríbenos a [correo de contacto] indicando el servicio y el motivo. '
            .'Responderemos en un plazo de [plazo de respuesta].</p>'
            .'<h2>5. Forma del reembolso</h2>'
            .'<p>El reembolso se realiza por el mismo medio de pago usado en la compra.</p>';
    }
}
