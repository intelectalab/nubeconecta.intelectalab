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
 * Son las entradas que ventas ofrece y diseño/equipo instalan para una marca
 * (los sitios se arman en modo manual; estas filas NO renderizan solas). Llena la
 * biblioteca para que no esté vacía — el contenido real del tema (paquete/manifiesto
 * completo) lo aporta diseño después. Idempotente por `code`. Fuera de DatabaseSeeder:
 * ejecutar a mano (php artisan db:seed --class=Database\\Seeders\\SiteTemplateSeeder).
 */
final class SiteTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $organizationId = app(CurrentOrganization::class)->id();
        $now = now();

        /** @var list<array{code:string,name:string,segment:string,description:string}> $templates */
        $templates = [
            [
                'code' => 'pyme-corporativa',
                'name' => 'Pyme Corporativa',
                'segment' => 'smb_b2b',
                'description' => 'Sitio institucional para pequeñas y medianas empresas: presentación, servicios, confianza y contacto. Pensado para quien revende hosting y correo a negocios.',
            ],
            [
                'code' => 'cloud-pro',
                'name' => 'Cloud Pro',
                'segment' => 'cloud_vps',
                'description' => 'Enfocada en la venta de VPS y nube: planes con especificaciones, comparativa y compra en línea. Para revendedores de infraestructura.',
            ],
            [
                'code' => 'emprende-ya',
                'name' => 'Emprende Ya',
                'segment' => 'entrepreneurs',
                'description' => 'Landing simple y directa para emprendedores: una oferta clara, precios y botón de compra. Rápida de lanzar.',
            ],
            [
                'code' => 'agencia-digital',
                'name' => 'Agencia Digital',
                'segment' => 'agency',
                'description' => 'Para agencias que revenden hosting, dominios y páginas web dentro de sus servicios: portafolio, planes y contacto.',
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
                'manifest' => json_encode([
                    'secciones' => ['portada', 'servicios', 'planes', 'contacto'],
                    'nota' => 'Plantilla de arranque. El sitio final lo arma el equipo con la marca del cliente (modo manual).',
                ], JSON_UNESCAPED_UNICODE),
                'changelog' => 'Versión inicial del catálogo de arranque.',
                'status' => 'published',
                'published_at' => $now,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
