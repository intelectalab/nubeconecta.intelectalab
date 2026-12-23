<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NotificationsSeeder extends Seeder
{
    public function run(): void
    {
        $orgId = app(CurrentOrganization::class)->id();
        $now = now();
        $templates = [
            ['ticket.customer_reply', 'Respuesta a su ticket {{numero}}', '<p>Hola {{cliente}},</p><p>Hay una nueva respuesta en su ticket <strong>{{numero}}</strong>.</p><p>Asunto: {{asunto}}</p><p>{{mensaje}}</p>', ['numero', 'cliente', 'mensaje', 'asunto'], 'canned_reply'],
            ['ticket.critical', 'Ticket crítico {{numero}}: {{asunto}}', '<p>Entró un ticket <strong>crítico</strong> que necesita atención inmediata.</p><p>Número: <strong>{{numero}}</strong><br>Asunto: {{asunto}}<br>Cliente: {{cliente}}{{prioritario}}<br>Vence la primera respuesta: {{vence}}</p><p><a href="{{enlace}}">Abrir el ticket en el panel</a></p>', ['numero', 'asunto', 'cliente', 'prioritario', 'vence', 'enlace'], 'notice'],
            ['ticket.received', 'Recibimos tu ticket {{numero}}', '<p>Hola,</p><p>Recibimos tu mensaje y registramos el ticket <strong>{{numero}}</strong>.</p><p>Asunto: {{asunto}}<br>Prioridad: {{prioridad}}</p><p>Nuestro equipo de soporte ya fue avisado y te contactaremos lo antes posible{{primera_respuesta}}.</p><p>Si nos escribiste fuera del horario de atención, te atenderemos en nuestro próximo horario hábil{{atencion_desde}}.</p><p>Puedes responder a este correo o ver el estado del ticket desde tu portal de cliente.</p>', ['numero', 'asunto', 'prioridad', 'primera_respuesta', 'atencion_desde'], 'notice'],
            ['complaint.received', 'Hemos recibido su reclamo {{numero}}', '<p>Hola {{nombre}},</p><p>Confirmamos la recepcion de su reclamo en el Libro de Reclamaciones.</p><p>Numero de registro: <strong>{{numero}}</strong>.</p><p>Codigo: {{codigo}}</p>', ['numero', 'codigo', 'nombre'], 'complaint_response'],
            ['privacy_request.received', 'Recibimos su solicitud de datos personales {{codigo}}', '<p>Hola {{nombre}},</p><p>Confirmamos la recepcion de su solicitud sobre sus datos personales (Ley 29733).</p><p>Codigo de seguimiento: <strong>{{codigo}}</strong>.</p><p>Para atenderla verificaremos su identidad y le responderemos dentro del plazo legal.</p>', ['codigo', 'nombre'], 'notice'],
            ['service.access_ready', 'Tu servicio {{servicio}} ya esta listo', '<p>Hola,</p><p>Tu servicio <strong>{{servicio}}</strong> ya esta activo y listo para usar.</p><p>Datos de conexion:</p><ul><li>IP: <strong>{{ip}}</strong></li><li>Usuario: <strong>{{usuario}}</strong></li></ul><p>Por seguridad, la contrasena no se envia por correo: entra a tu portal para verla y seguir la guia de conexion: {{portal_url}}</p>', ['servicio', 'ip', 'usuario', 'portal_url'], 'notice'],
            ['checkout.purchase_confirmation', 'Bienvenido: confirmamos tu compra {{numero}}', '<p>Hola {{cliente}},</p><p>Gracias por tu compra. Confirmamos que recibimos tu pago y ya te dimos de alta como cliente.</p><p>Comprobante: <strong>{{numero}}</strong><br>Fecha: {{fecha}}</p><p>Detalle de tu compra:</p><p>{{detalle}}</p><p>Total pagado: <strong>{{total}}</strong></p><p>Aprovisionaremos tus servicios lo antes posible y te avisaremos cuando esten listos.</p><p>Ya puedes entrar a tu portal de cliente: <a href="{{portal_url}}">{{portal_url}}</a>. Para crear tu contrasena te enviamos un correo aparte con un enlace seguro de un solo uso.</p>', ['cliente', 'numero', 'fecha', 'detalle', 'total', 'portal_url'], 'notice'],
            ['billing.invoice_issued', 'Tienes un comprobante por pagar: {{numero}}', '<p>Hola {{cliente}},</p><p>Emitimos tu comprobante <strong>{{numero}}</strong> con fecha {{fecha}}.</p><p>Detalle:</p><p>{{detalle}}</p><p>Total: <strong>{{total}}</strong><br>Saldo por pagar: <strong>{{saldo}}</strong><br>Vence: <strong>{{vence}}</strong></p><p>Puedes pagarlo desde tu portal de cliente. Si ya lo pagaste, ignora este mensaje.</p>', ['cliente', 'numero', 'fecha', 'vence', 'total', 'saldo', 'detalle'], 'notice'],
            ['billing.payment_received', 'Recibimos tu pago del comprobante {{numero}}', '<p>Hola {{cliente}},</p><p>Confirmamos el pago de tu comprobante <strong>{{numero}}</strong> el {{fecha}}.</p><p>Detalle:</p><p>{{detalle}}</p><p>Total pagado: <strong>{{total}}</strong></p><p>Gracias. Puedes ver tus comprobantes en el portal de cliente.</p>', ['cliente', 'numero', 'fecha', 'total', 'detalle'], 'notice'],
            ['dunning.renewal_notice', 'Tu comprobante {{numero}} vence pronto', '<p>Hola {{cliente}},</p><p>Te recordamos que el comprobante <strong>{{numero}}</strong> vence el <strong>{{vence}}</strong> (en {{dias}} dias).</p><p>Saldo por pagar: <strong>{{saldo}}</strong> de un total de {{total}}.</p><p>Paga a tiempo desde tu portal de cliente para mantener tu servicio activo.</p>', ['cliente', 'numero', 'vence', 'total', 'saldo', 'dias'], 'notice'],
            ['dunning.due_notice', 'Hoy vence tu comprobante {{numero}}', '<p>Hola {{cliente}},</p><p>Tu comprobante <strong>{{numero}}</strong> vence hoy ({{vence}}).</p><p>Saldo por pagar: <strong>{{saldo}}</strong> de un total de {{total}}.</p><p>Paga desde tu portal de cliente para evitar inconvenientes con tu servicio.</p>', ['cliente', 'numero', 'vence', 'total', 'saldo'], 'notice'],
            ['dunning.suspension_notice', 'Comprobante {{numero}} vencido: tu servicio puede suspenderse', '<p>Hola {{cliente}},</p><p>El comprobante <strong>{{numero}}</strong> venció el {{vence}} y lleva {{dias}} dias de atraso.</p><p>Saldo pendiente: <strong>{{saldo}}</strong>.</p><p>Si no registramos el pago, tu servicio <strong>puede ser suspendido</strong>. Regulariza desde tu portal de cliente lo antes posible.</p>', ['cliente', 'numero', 'vence', 'saldo', 'dias'], 'notice'],
            ['service.activated', 'Tu servicio {{servicio}} ya esta activo', '<p>Hola {{cliente}},</p><p>Tu servicio <strong>{{servicio}}</strong> quedo activo el {{fecha}}.</p><p>Puedes ver sus detalles en tu portal de cliente.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
            ['service.suspended', 'Tu servicio {{servicio}} fue suspendido', '<p>Hola {{cliente}},</p><p>Tu servicio <strong>{{servicio}}</strong> fue suspendido el {{fecha}}.</p><p>Si crees que es un error o quieres regularizarlo, contacta con soporte o revisa tus comprobantes pendientes en el portal.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
            ['service.reactivated', 'Tu servicio {{servicio}} fue reactivado', '<p>Hola {{cliente}},</p><p>Buenas noticias: tu servicio <strong>{{servicio}}</strong> fue reactivado el {{fecha}} y ya esta disponible otra vez.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
            ['service.cancelled', 'Tu servicio {{servicio}} fue dado de baja', '<p>Hola {{cliente}},</p><p>Tu servicio <strong>{{servicio}}</strong> fue dado de baja el {{fecha}}.</p><p>Si necesitas reactivarlo o tienes dudas, contacta con soporte.</p>', ['cliente', 'servicio', 'fecha'], 'notice'],
            ['domain.expiry_notice', 'Tu dominio {{dominio}} vence {{cuando}}', '<p>Hola {{cliente}},</p><p>Tu dominio <strong>{{dominio}}</strong> vence <strong>{{cuando}}</strong> ({{vence}}).</p><p>Para no perderlo, renuevalo a tiempo desde tu portal de cliente o contacta con soporte.</p>', ['cliente', 'dominio', 'cuando', 'vence'], 'notice'],
        ];

        foreach ($templates as [$code, $subject, $body, $variables, $category]) {
            $key = ['organization_id' => $orgId, 'code' => $code, 'channel' => 'email'];
            $values = [
                'brand_id' => null,
                'locale' => 'es',
                'country' => null,
                'subject' => $subject,
                'body' => $body,
                'variables' => json_encode($variables, JSON_THROW_ON_ERROR),
                'is_active' => true,
                'category' => $category,
                'content_format' => 'html',
                'version' => 1,
                'updated_at' => $now,
            ];
            $updated = DB::table('notification_templates')->where($key)->update($values);
            if ($updated === 0 && ! DB::table('notification_templates')->where($key)->exists()) {
                DB::table('notification_templates')->insertOrIgnore($key + ['id' => (string) Str::uuid()] + $values + ['created_at' => $now]);
            }
        }
    }
}
