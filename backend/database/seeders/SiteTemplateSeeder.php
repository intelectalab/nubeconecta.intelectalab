<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\Organization;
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
 * instalación. `diseno` elige el estilo y la portada de las páginas (resources/views/sitio/paginas). Idempotente por `code`. Fuera de DatabaseSeeder: ejecutar a mano
 * (php artisan db:seed --class=Database\\Seeders\\SiteTemplateSeeder).
 */
final class SiteTemplateSeeder extends Seeder
{
    public function run(): void
    {
        // La biblioteca es de la operadora: de ahí la leen todas las empresas (MySiteService::templates).
        $organizationId = (string) (Organization::query()->operators()->orderBy('created_at')->value('id') ?? app(CurrentOrganization::class)->id());
        $now = now();

        /** @var list<array{code:string,name:string,segment:string,description:string,diseno:array<string,string>,titulo:string,subtitulo:string,ventajas:list<array{titulo:string,texto:string}>}> $templates */
        $templates = [
            [
                'code' => 'pyme-corporativa', 'name' => 'Pyme Corporativa', 'segment' => 'smb_b2b',
                'description' => 'Clara y ordenada. Para quien vende hosting y correo a empresas.',
                'diseno' => ['estilo' => 'claro', 'portada' => 'dividida'],
                'titulo' => 'Hosting y correo para su empresa',
                'subtitulo' => 'Su página web y sus correos con el nombre de su empresa, en un solo proveedor.',
                'ventajas' => [
                    ['titulo' => 'Correo con su dominio', 'texto' => 'Cuentas como ventas@suempresa.com para todo su equipo.'],
                    ['titulo' => 'Certificado SSL', 'texto' => 'Sus clientes navegan con conexión segura.'],
                    ['titulo' => 'Todo en un solo lugar', 'texto' => 'Servicios, comprobantes y consultas desde su área de clientes.'],
                ],
            ],
            [
                'code' => 'cloud-pro', 'name' => 'Cloud Pro', 'segment' => 'cloud_vps',
                'description' => 'Oscura y técnica. Para quien vende servidores, VPS y hosting.',
                'diseno' => ['estilo' => 'oscuro', 'portada' => 'dividida'],
                'titulo' => 'Servidores y hosting listos para crecer',
                'subtitulo' => 'Elija los recursos que necesita hoy y cambie de plan cuando su proyecto lo pida.',
                'ventajas' => [
                    ['titulo' => 'Recursos claros', 'texto' => 'Cada plan indica lo que incluye y cuánto cuesta renovarlo.'],
                    ['titulo' => 'Cambio de plan', 'texto' => 'Pase a un plan mayor desde su área de clientes.'],
                    ['titulo' => 'Panel de control', 'texto' => 'Administre archivos, bases de datos y correos.'],
                ],
            ],
            [
                'code' => 'emprende-ya', 'name' => 'Emprende Ya', 'segment' => 'entrepreneurs',
                'description' => 'Amable y directa. Una oferta clara para quien recién empieza.',
                'diseno' => ['estilo' => 'suave', 'portada' => 'centrada'],
                'titulo' => 'Ponga su negocio en internet',
                'subtitulo' => 'Dominio, hosting y correo para empezar, sin complicaciones.',
                'ventajas' => [
                    ['titulo' => 'Empiece con poco', 'texto' => 'Contrate solo lo que necesita y amplíe después.'],
                    ['titulo' => 'Pago en línea', 'texto' => 'Pague con tarjeta y reciba su comprobante.'],
                    ['titulo' => 'Le ayudamos', 'texto' => 'Escríbanos si no sabe qué plan elegir.'],
                ],
            ],
            [
                'code' => 'agencia-digital', 'name' => 'Agencia Digital', 'segment' => 'agency',
                'description' => 'De líneas rectas y portada de color. Para agencias que suman hosting a sus servicios.',
                'diseno' => ['estilo' => 'editorial', 'portada' => 'franja'],
                'titulo' => 'Su web, su hosting y su dominio con un solo equipo',
                'subtitulo' => 'Diseñamos, alojamos y mantenemos la página de su empresa.',
                'ventajas' => [
                    ['titulo' => 'Diseño y desarrollo', 'texto' => 'Páginas hechas para su negocio.'],
                    ['titulo' => 'Hosting y dominios', 'texto' => 'Incluidos en el mismo servicio.'],
                    ['titulo' => 'Mantenimiento', 'texto' => 'Cambios y mejoras cuando los necesite.'],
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
                $latest = DB::table('site_template_versions')->where('site_template_id', $existing->id)->orderByDesc('created_at')->first(['id', 'manifest']);
                $manifest = $this->manifest($template);
                if ($latest !== null && isset(json_decode((string) $latest->manifest, true)['diseno'])) {
                    DB::table('site_template_versions')->where('id', $latest->id)->update(['manifest' => json_encode($manifest, JSON_UNESCAPED_UNICODE), 'updated_at' => $now]);
                } else {
                    // Los sitios ya instalados siguen con su versión de una página hasta que la empresa decida pasarse.
                    DB::table('site_template_versions')->where('site_template_id', $existing->id)->where('status', 'published')->update(['status' => 'superseded', 'updated_at' => $now]);
                    $this->insertVersion((string) $existing->id, $organizationId, 'v2', $manifest, 'Varias páginas y venta en línea.');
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

            $this->insertVersion($templateId, $organizationId, 'v2', $this->manifest($template), 'Varias páginas y venta en línea.');
        }
    }

    /** @param array<string, mixed> $manifest */
    private function insertVersion(string $templateId, string $organizationId, string $label, array $manifest, string $changelog): void
    {
        DB::table('site_template_versions')->insert(['id' => (string) Str::uuid(), 'organization_id' => $organizationId, 'site_template_id' => $templateId, 'version_label' => $label,
            'manifest' => json_encode($manifest, JSON_UNESCAPED_UNICODE), 'changelog' => $changelog, 'status' => 'published', 'published_at' => now(), 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Diseño, secciones editables y textos de arranque. Los textos no prometen nada que dependa de cada empresa
     * (horarios, garantías, disponibilidad): eso lo escribe ella. Los precios y planes nunca van aquí (RN-WCN-021).
     *
     * @param  array<string, mixed>  $t
     * @return array<string, mixed>
     */
    private function manifest(array $t): array
    {
        $f = static fn (string $key, string $label, string $type, mixed $default = ''): array => compact('key', 'label', 'type', 'default');

        return [
            'diseno' => $t['diseno'],
            'paginas' => ['inicio', 'planes', 'dominios', 'nosotros', 'contacto', 'legales', 'libro-de-reclamaciones'],
            'secciones' => [
                ['key' => 'marca', 'titulo' => 'Logotipo', 'campos' => [$f('logo', 'Logotipo (vacío: se muestra el nombre de su marca)', 'imagen')]],
                ['key' => 'portada', 'titulo' => 'Portada', 'campos' => [$f('titulo', 'Título principal', 'text', $t['titulo']), $f('subtitulo', 'Texto debajo del título', 'textarea', $t['subtitulo']), $f('cta_texto', 'Texto del botón', 'text', 'Ver planes'), $f('imagen', 'Foto de portada (opcional)', 'imagen')]],
                ['key' => 'planes', 'titulo' => 'Planes', 'campos' => [$f('titulo', 'Título', 'text', 'Elija su plan'), $f('nota', 'Nota bajo el título', 'textarea', 'Pague en línea y reciba su comprobante.')]],
                ['key' => 'dominios', 'titulo' => 'Dominios', 'campos' => [$f('mostrar', 'Mostrar el buscador de dominios', 'si_no', true), $f('titulo', 'Título', 'text', 'Busque su dominio'), $f('texto', 'Texto', 'textarea', 'Escriba el nombre que quiere y vea si está libre.')]],
                ['key' => 'ventajas', 'titulo' => 'Ventajas', 'campos' => [$f('titulo', 'Título', 'text', 'Lo que recibe'), $f('items', 'Ventajas', 'pares', $t['ventajas'])]],
                ['key' => 'preguntas', 'titulo' => 'Preguntas frecuentes', 'campos' => [$f('titulo', 'Título', 'text', 'Preguntas frecuentes'), $f('items', 'Preguntas y respuestas', 'pares', [
                    ['titulo' => '¿Cómo pago?', 'texto' => 'Con tarjeta, en la página segura de Mercado Pago.'],
                    ['titulo' => '¿Cuándo recibo mis accesos?', 'texto' => 'Al confirmarse el pago le enviamos los siguientes pasos a su correo.'],
                    ['titulo' => '¿Dónde veo mis servicios y comprobantes?', 'texto' => 'En su área de clientes. El acceso llega a su correo después de la compra.'],
                ])]],
                ['key' => 'nosotros', 'titulo' => 'Nosotros', 'campos' => [$f('titulo', 'Título', 'text', 'Nosotros'), $f('texto', 'Quiénes son (vacío: la página no aparece)', 'textarea'), $f('imagen', 'Foto del equipo o del local (opcional)', 'imagen')]],
                ['key' => 'contacto', 'titulo' => 'Contacto', 'campos' => [$f('titulo', 'Título', 'text', 'Hablemos'), $f('email', 'Correo', 'text'), $f('telefono', 'Teléfono', 'text'), $f('whatsapp', 'WhatsApp (con código de país)', 'text'), $f('direccion', 'Dirección', 'textarea'), $f('horario', 'Horario de atención', 'text')]],
                ['key' => 'buscadores', 'titulo' => 'Google y redes', 'campos' => [$f('titulo', 'Título en Google', 'text'), $f('descripcion', 'Descripción en Google', 'textarea')]],
            ],
        ];
    }
}
