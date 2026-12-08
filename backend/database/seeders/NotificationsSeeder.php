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
            ['complaint.received', 'Hemos recibido su reclamo {{numero}}', '<p>Hola {{nombre}},</p><p>Confirmamos la recepcion de su reclamo en el Libro de Reclamaciones.</p><p>Numero de registro: <strong>{{numero}}</strong>.</p><p>Codigo: {{codigo}}</p>', ['numero', 'codigo', 'nombre'], 'complaint_response'],
            ['service.access_ready', 'Tu servicio {{servicio}} ya esta listo', '<p>Hola,</p><p>Tu servicio <strong>{{servicio}}</strong> ya esta activo y listo para usar.</p><p>Datos de conexion:</p><ul><li>IP: <strong>{{ip}}</strong></li><li>Usuario: <strong>{{usuario}}</strong></li></ul><p>Por seguridad, la contrasena no se envia por correo: entra a tu portal para verla y seguir la guia de conexion: {{portal_url}}</p>', ['servicio', 'ip', 'usuario', 'portal_url'], 'notice'],
            ['checkout.purchase_confirmation', 'Confirmacion de tu compra {{numero}}', '<p>Hola {{cliente}},</p><p>Gracias por tu compra. Confirmamos que recibimos tu pago.</p><p>Comprobante: <strong>{{numero}}</strong><br>Fecha: {{fecha}}</p><p>Detalle de tu compra:</p><p>{{detalle}}</p><p>Total pagado: <strong>{{total}}</strong></p><p>En breve activaremos tu servicio y te avisaremos cuando este listo. Si creamos tu acceso al portal, recibiras un correo aparte con el enlace.</p>', ['cliente', 'numero', 'fecha', 'detalle', 'total'], 'notice'],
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
