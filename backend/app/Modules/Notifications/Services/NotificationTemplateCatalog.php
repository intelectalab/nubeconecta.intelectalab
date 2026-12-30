<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

/**
 * Plantillas de correo de fábrica (es, sin marca). El seeder las carga en la operadora y
 * NotificationService las copia a una organización la primera vez que las necesita: así los
 * inquilinos nuevos y las plantillas agregadas en una versión nueva funcionan sin migración.
 * Una plantilla que la organización ya tiene, aunque esté inactiva, no se toca.
 *
 * Las variables terminadas en `_html` entran como HTML saneado; el resto se escapa.
 */
final class NotificationTemplateCatalog
{
    /** @var list<array{0: string, 1: string, 2: string, 3: list<string>, 4: string}> código, asunto, cuerpo, variables, categoría */
    public const ALL = [
        ['ticket.customer_reply', 'Respuesta a su ticket {{numero}}', '<p>Hola {{cliente}},</p><p>Hay una nueva respuesta en su ticket <strong>{{numero}}</strong>.</p><p>Asunto: {{asunto}}</p><p>{{mensaje}}</p>', ['numero', 'cliente', 'mensaje', 'asunto'], 'canned_reply'],
        ['ticket.critical', 'Ticket crítico {{numero}}: {{asunto}}', '<p>Entró un ticket <strong>crítico</strong> que necesita atención inmediata.</p><p>Número: <strong>{{numero}}</strong><br>Asunto: {{asunto}}<br>Cliente: {{cliente}}{{prioritario}}<br>Vence la primera respuesta: {{vence}}</p><p><a href="{{enlace}}">Abrir el ticket en el panel</a></p>', ['numero', 'asunto', 'cliente', 'prioritario', 'vence', 'enlace'], 'notice'],
        ['ticket.received', 'Recibimos tu ticket {{numero}}', '<p>Hola,</p><p>Recibimos tu mensaje y registramos el ticket <strong>{{numero}}</strong>.</p><p>Asunto: {{asunto}}<br>Prioridad: {{prioridad}}</p><p>Nuestro equipo de soporte ya fue avisado y te contactaremos lo antes posible{{primera_respuesta}}.</p><p>Si nos escribiste fuera del horario de atención, te atenderemos en nuestro próximo horario hábil{{atencion_desde}}.</p><p>Puedes responder a este correo o ver el estado del ticket desde tu portal de cliente.</p>', ['numero', 'asunto', 'prioridad', 'primera_respuesta', 'atencion_desde'], 'notice'],
        ['complaint.received', 'Hemos recibido su reclamo {{numero}}', '<p>Hola {{nombre}},</p><p>Confirmamos la recepcion de su reclamo en el Libro de Reclamaciones.</p><p>Numero de registro: <strong>{{numero}}</strong>.</p><p>Codigo: {{codigo}}</p>', ['numero', 'codigo', 'nombre'], 'complaint_response'],
        ['privacy_request.received', 'Recibimos su solicitud de datos personales {{codigo}}', '<p>Hola {{nombre}},</p><p>Confirmamos la recepcion de su solicitud sobre sus datos personales (Ley 29733).</p><p>Codigo de seguimiento: <strong>{{codigo}}</strong>.</p><p>Para atenderla verificaremos su identidad y le responderemos dentro del plazo legal.</p>', ['codigo', 'nombre'], 'notice'],
        ['service.access_ready', 'Tu servicio {{servicio}} ya esta listo', '<p>Hola,</p><p>Tu servicio <strong>{{servicio}}</strong> ya esta activo y listo para usar.</p><p>Datos de conexion:</p><ul><li>IP: <strong>{{ip}}</strong></li><li>Usuario: <strong>{{usuario}}</strong></li></ul><p>Por seguridad, la contrasena no se envia por correo: entra a tu portal para verla y seguir la guia de conexion: {{portal_url}}</p>', ['servicio', 'ip', 'usuario', 'portal_url'], 'notice'],
        ['checkout.purchase_confirmation', 'Bienvenido: confirmamos tu compra {{numero}}', '<p>Hola {{cliente}},</p><p>Gracias por tu compra. Confirmamos que recibimos tu pago y ya te dimos de alta como cliente.</p><p>Comprobante: <strong>{{numero}}</strong><br>Fecha: {{fecha}}</p><p>Detalle de tu compra:</p><p>{{detalle}}</p><p>Total pagado: <strong>{{total}}</strong></p><p>Aprovisionaremos tus servicios lo antes posible y te avisaremos cuando esten listos.</p><p>Ya puedes entrar a tu portal de cliente: <a href="{{portal_url}}">{{portal_url}}</a>. Para crear tu contrasena te enviamos un correo aparte con un enlace seguro de un solo uso.</p>', ['cliente', 'numero', 'fecha', 'detalle', 'total', 'portal_url'], 'notice'],
        ['checkout.email_verification', 'Tu código para confirmar la compra: {{codigo}}', '<p>Hola {{cliente}},</p><p>Para confirmar tu compra necesitamos verificar tu correo. Ingresa este código en la página de compra:</p><p style="font-size:28px;font-weight:bold;letter-spacing:4px">{{codigo}}</p><p>El código vence en unos minutos. Si no intentaste comprar, puedes ignorar este mensaje.</p>', ['cliente', 'codigo'], 'notice'],
        ['billing.invoice_issued', 'Tienes un comprobante por pagar: {{numero}}', '<p>Hola {{cliente}},</p><p>Emitimos tu comprobante <strong>{{numero}}</strong> con fecha {{fecha}}.</p><p>Detalle:</p><p>{{detalle}}</p><p>Total: <strong>{{total}}</strong><br>Saldo por pagar: <strong>{{saldo}}</strong><br>Vence: <strong>{{vence}}</strong></p><p>Puedes pagarlo desde tu portal de cliente. Si ya lo pagaste, ignora este mensaje.</p>', ['cliente', 'numero', 'fecha', 'vence', 'total', 'saldo', 'detalle'], 'notice'],
        ['billing.payment_received', 'Recibimos tu pago del comprobante {{numero}}', '<p>Hola {{cliente}},</p><p>Confirmamos el pago de tu comprobante <strong>{{numero}}</strong> el {{fecha}}.</p><p>Detalle:</p><p>{{detalle}}</p><p>Total pagado: <strong>{{total}}</strong></p><p>Gracias. Puedes ver tus comprobantes en el portal de cliente.</p>', ['cliente', 'numero', 'fecha', 'total', 'detalle'], 'notice'],
        ['dunning.renewal_notice', 'Tu comprobante {{numero}} vence pronto', '<p>Hola {{cliente}},</p><p>Te recordamos que el comprobante <strong>{{numero}}</strong> vence el <strong>{{vence}}</strong> (en {{dias}} dias).</p><p>Saldo por pagar: <strong>{{saldo}}</strong> de un total de {{total}}.</p><p>Paga a tiempo desde tu portal de cliente para mantener tu servicio activo.</p>', ['cliente', 'numero', 'vence', 'total', 'saldo', 'dias'], 'notice'],
        ['dunning.due_notice', 'Hoy vence tu comprobante {{numero}}', '<p>Hola {{cliente}},</p><p>Tu comprobante <strong>{{numero}}</strong> vence hoy ({{vence}}).</p><p>Saldo por pagar: <strong>{{saldo}}</strong> de un total de {{total}}.</p><p>Paga desde tu portal de cliente para evitar inconvenientes con tu servicio.</p>', ['cliente', 'numero', 'vence', 'total', 'saldo'], 'notice'],
        ['dunning.suspension_notice', 'Comprobante {{numero}} vencido: tu servicio puede suspenderse', '<p>Hola {{cliente}},</p><p>El comprobante <strong>{{numero}}</strong> venció el {{vence}} y lleva {{dias}} dias de atraso.</p><p>Saldo pendiente: <strong>{{saldo}}</strong>.</p><p>Si no registramos el pago, tu servicio <strong>puede ser suspendido</strong>. Regulariza desde tu portal de cliente lo antes posible.</p>', ['cliente', 'numero', 'vence', 'saldo', 'dias'], 'notice'],
        ['service.activated', 'Tu servicio {{servicio}} ya esta activo', '<p>Hola {{cliente}},</p><p>Tu servicio <strong>{{servicio}}</strong> quedo activo el {{fecha}}.</p><p>Puedes ver sus detalles en tu portal de cliente.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
        ['service.suspended', 'Tu servicio {{servicio}} fue suspendido', '<p>Hola {{cliente}},</p><p>Tu servicio <strong>{{servicio}}</strong> fue suspendido el {{fecha}}.</p><p>Si crees que es un error o quieres regularizarlo, contacta con soporte o revisa tus comprobantes pendientes en el portal.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
        ['service.reactivated', 'Tu servicio {{servicio}} fue reactivado', '<p>Hola {{cliente}},</p><p>Buenas noticias: tu servicio <strong>{{servicio}}</strong> fue reactivado el {{fecha}} y ya esta disponible otra vez.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
        ['service.cancelled', 'Tu servicio {{servicio}} fue dado de baja', '<p>Hola {{cliente}},</p><p>Tu servicio <strong>{{servicio}}</strong> fue dado de baja el {{fecha}}.</p><p>Si necesitas reactivarlo o tienes dudas, contacta con soporte.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
        ['service.plan_changed', 'Su servicio {{servicio}} cambió de plan', '<p>Hola {{cliente}},</p><p>Aplicamos el cambio que pidió: <strong>{{servicio}}</strong> ahora tiene el plan <strong>{{plan}}</strong>.</p><p>Puede ver el detalle en su área de clientes: <a href="{{enlace}}">{{enlace}}</a></p>', ['cliente', 'servicio', 'plan', 'enlace'], 'notice'],
        ['service.cancellation_scheduled', 'Confirmamos la cancelación de {{servicio}}', '<p>Hola {{cliente}},</p><p>Aceptamos su solicitud. <strong>{{servicio}}</strong> seguirá activo hasta el <strong>{{fecha}}</strong> y no se renovará.</p><p>Antes de esa fecha, guarde una copia de su información. Si cambia de opinión, puede anular la cancelación desde su área de clientes: <a href="{{enlace}}">{{enlace}}</a></p>', ['cliente', 'servicio', 'fecha', 'enlace'], 'notice'],
        ['service.request_rejected', 'Respuesta a su solicitud sobre {{servicio}}', '<p>Hola {{cliente}},</p><p>No pudimos atender su solicitud sobre <strong>{{servicio}}</strong>. El servicio sigue igual.</p><p>Motivo: {{motivo}}</p><p>Si tiene dudas, escríbanos desde su área de clientes: <a href="{{enlace}}">{{enlace}}</a></p>', ['cliente', 'servicio', 'motivo', 'enlace'], 'notice'],
        ['domain.expiry_notice', 'Tu dominio {{dominio}} vence {{cuando}}', '<p>Hola {{cliente}},</p><p>Tu dominio <strong>{{dominio}}</strong> vence <strong>{{cuando}}</strong> ({{vence}}).</p><p>Para no perderlo, renuevalo a tiempo desde tu portal de cliente o contacta con soporte.</p>', ['cliente', 'dominio', 'cuando', 'vence'], 'notice'],
        ['complaint.response', 'Respuesta a su {{tipo}} {{codigo}} del Libro de Reclamaciones', '<p>Hola {{nombre}},</p><p>Esta es la respuesta de {{marca}} a su {{tipo}} <strong>{{codigo}}</strong>, registrado el {{fecha}} en el Libro de Reclamaciones.</p>{{respuesta_html}}<p>Conserve este correo como constancia de la respuesta.</p>', ['nombre', 'marca', 'tipo', 'codigo', 'fecha', 'respuesta_html'], 'complaint_response'],
        ['quote.sent', '{{documento}} {{numero}} de {{marca}}', '<p>Hola {{cliente}},</p><p>Adjuntamos en PDF la {{documento_minuscula}} <strong>{{numero}}</strong>.</p><p>Total: <strong>{{total}}</strong><br>Válida hasta: {{valida_hasta}}</p><p>Si tiene alguna consulta, responda a este correo.</p><p>{{marca}}</p>', ['cliente', 'documento', 'documento_minuscula', 'numero', 'total', 'valida_hasta', 'marca'], 'notice'],
        ['contract.sent', 'Contrato {{numero}} de {{marca}} para su revisión y firma', '<p>Hola {{cliente}},</p><p>Adjuntamos en PDF el contrato <strong>{{numero}}</strong>.</p><p>Puede revisarlo y firmarlo desde su portal de cliente: <a href="{{enlace}}">{{enlace}}</a></p><p>{{marca}}</p>', ['cliente', 'numero', 'enlace', 'marca'], 'notice'],
    ];

    /** @return array{0: string, 1: string, 2: string, 3: list<string>, 4: string}|null */
    public static function find(string $code): ?array
    {
        foreach (self::ALL as $template) {
            if ($template[0] === $code) {
                return $template;
            }
        }

        return null;
    }
}
