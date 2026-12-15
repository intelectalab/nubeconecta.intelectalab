<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Catálogo de arranque de la biblioteca de plantillas de sitio (M-WCN §15).
 *
 * Cada versión trae un MANIFIESTO con esquema de secciones y campos editables (fase 2):
 * el inquilino rellena «sus cosas» desde «Mi sitio» y el sistema renderiza el sitio con
 * su marca. Los valores `default` son el contenido de ejemplo con que arranca cada
 * instalación. Idempotente por `code`. Fuera de DatabaseSeeder: ejecutar a mano
 * (php artisan db:seed --class=Database\\Seeders\\SiteTemplateSeeder).
 */
final class SiteTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $organizationId = app(CurrentOrganization::class)->id();
        $now = now();

        /** @var list<array{code:string,name:string,segment:string,description:string,copy:array<string,mixed>}> $templates */
        $templates = [
            [
                'code' => 'pyme-corporativa',
                'name' => 'Pyme Corporativa',
                'segment' => 'smb_b2b',
                'description' => 'Sitio institucional para pequeñas y medianas empresas: presentación, servicios, confianza y contacto. Pensado para quien revende hosting y correo a negocios.',
                'copy' => [
                    'portada_titulo' => 'Soluciones de hosting para tu empresa',
                    'portada_subtitulo' => 'Alojamiento web, correo corporativo y soporte cercano para que tu negocio esté siempre en línea.',
                    'servicios' => ['Hosting web administrado', 'Correo corporativo', 'Dominios y certificados SSL', 'Respaldo diario'],
                ],
            ],
            [
                'code' => 'cloud-pro',
                'name' => 'Cloud Pro',
                'segment' => 'cloud_vps',
                'description' => 'Enfocada en la venta de VPS y nube: planes con especificaciones, comparativa y compra en línea. Para revendedores de infraestructura.',
                'copy' => [
                    'portada_titulo' => 'Servidores en la nube a tu medida',
                    'portada_subtitulo' => 'VPS y nube con recursos garantizados, panel de control y escalado cuando lo necesites.',
                    'servicios' => ['VPS con SSD NVMe', 'Escalado de recursos', 'Snapshots y respaldos', 'Soporte técnico 24/7'],
                ],
            ],
            [
                'code' => 'emprende-ya',
                'name' => 'Emprende Ya',
                'segment' => 'entrepreneurs',
                'description' => 'Landing simple y directa para emprendedores: una oferta clara, precios y botón de compra. Rápida de lanzar.',
                'copy' => [
                    'portada_titulo' => 'Tu página web lista hoy',
                    'portada_subtitulo' => 'Todo lo que necesitas para poner tu idea en línea: dominio, hosting y una web sencilla.',
                    'servicios' => ['Dominio + hosting', 'Página lista para usar', 'Correo con tu dominio'],
                ],
            ],
            [
                'code' => 'agencia-digital',
                'name' => 'Agencia Digital',
                'segment' => 'agency',
                'description' => 'Para agencias que revenden hosting, dominios y páginas web dentro de sus servicios: portafolio, planes y contacto.',
                'copy' => [
                    'portada_titulo' => 'Hosting y web para tus clientes',
                    'portada_subtitulo' => 'Una agencia, todos los servicios: dominios, hosting, diseño y soporte bajo tu marca.',
                    'servicios' => ['Diseño y desarrollo web', 'Hosting y dominios', 'Mantenimiento y soporte', 'Posicionamiento'],
                ],
            ],
        ];

        $sortOrder = 0;

        foreach ($templates as $template) {
            $sortOrder++;

            $existing = DB::table('site_templates')
                ->where('organization_id', $organizationId)
                ->where('code', $template['code'])
                ->whereNull('deleted_at')
                ->first(['id']);

            if ($existing !== null) {
                // Ya existe: refresca metadatos y el MANIFIESTO de su última versión
                // (biblioteca de arranque provista por el sistema). El contenido del
                // inquilino vive en site_template_installs y NO se toca aquí.
                DB::table('site_templates')->where('id', $existing->id)->update([
                    'name' => $template['name'],
                    'segment' => $template['segment'],
                    'description' => $template['description'],
                    'updated_at' => $now,
                ]);
                $version = DB::table('site_template_versions')
                    ->where('site_template_id', $existing->id)
                    ->orderByDesc('created_at')
                    ->first(['id']);
                if ($version !== null) {
                    DB::table('site_template_versions')->where('id', $version->id)->update([
                        'manifest' => json_encode($this->manifest($template['copy']), JSON_UNESCAPED_UNICODE),
                        'updated_at' => $now,
                    ]);
                }

                continue;
            }

            $templateId = (string) Str::uuid();
            DB::table('site_templates')->insert([
                'id' => $templateId,
                'organization_id' => $organizationId,
                'code' => $template['code'],
                'name' => $template['name'],
                'segment' => $template['segment'],
                'description' => $template['description'],
                'status' => 'published',
                'sort_order' => $sortOrder,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('site_template_versions')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $organizationId,
                'site_template_id' => $templateId,
                'version_label' => 'v1',
                'manifest' => json_encode($this->manifest($template['copy']), JSON_UNESCAPED_UNICODE),
                'changelog' => 'Versión inicial del catálogo de arranque.',
                'status' => 'published',
                'published_at' => $now,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Manifiesto con el esquema de secciones y campos editables + contenido de ejemplo.
     * Las 4 plantillas comparten la estructura; cambia el `default` (copy por segmento).
     *
     * @param  array<string,mixed>  $copy
     * @return array<string,mixed>
     */
    private function manifest(array $copy): array
    {
        return [
            'secciones' => [
                [
                    'key' => 'portada',
                    'titulo' => 'Portada',
                    'campos' => [
                        ['key' => 'titulo', 'label' => 'Título principal', 'type' => 'text', 'default' => $copy['portada_titulo']],
                        ['key' => 'subtitulo', 'label' => 'Subtítulo', 'type' => 'textarea', 'default' => $copy['portada_subtitulo']],
                        ['key' => 'cta_texto', 'label' => 'Texto del botón', 'type' => 'text', 'default' => 'Ver planes'],
                    ],
                ],
                [
                    'key' => 'servicios',
                    'titulo' => 'Servicios',
                    'campos' => [
                        ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'default' => 'Lo que ofrecemos'],
                        ['key' => 'items', 'label' => 'Servicios (uno por línea)', 'type' => 'lista', 'default' => $copy['servicios']],
                    ],
                ],
                [
                    'key' => 'planes',
                    'titulo' => 'Planes',
                    'campos' => [
                        ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'default' => 'Elige tu plan'],
                        ['key' => 'nota', 'label' => 'Nota bajo los planes', 'type' => 'textarea', 'default' => 'Precios en soles, sin permanencia. Cancela cuando quieras.'],
                    ],
                ],
                [
                    'key' => 'contacto',
                    'titulo' => 'Contacto',
                    'campos' => [
                        ['key' => 'titulo', 'label' => 'Título de la sección', 'type' => 'text', 'default' => 'Hablemos'],
                        ['key' => 'email', 'label' => 'Correo de contacto', 'type' => 'text', 'default' => ''],
                        ['key' => 'telefono', 'label' => 'Teléfono / WhatsApp', 'type' => 'text', 'default' => ''],
                        ['key' => 'direccion', 'label' => 'Dirección', 'type' => 'textarea', 'default' => ''],
                    ],
                ],
            ],
            'nota' => 'Plantilla de arranque editable: el inquilino completa su contenido desde «Mi sitio» y el sistema lo renderiza con su marca.',
        ];
    }
}
