<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\MySiteService;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\SiteTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * «Mi sitio» (fase 2): el inquilino ve, edita y publica el contenido de su sitio
 * comercial. El esquema sale del manifiesto de la plantilla (que vive en la org
 * operadora) y el acceso se resuelve por la organización de la sesión (sin IDOR).
 */
final class MySiteTest extends IdentityTestCase
{
    private User $admin;

    private string $orgId;

    private SiteTemplateVersion $version;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->orgId = (string) $this->admin->organization_id;

        app(CurrentOrganization::class)->set($this->orgId);
        $this->seed(SiteTemplateSeeder::class);
        $this->version = SiteTemplateVersion::query()->where('status', 'published')->firstOrFail();
    }

    public function test_tenant_sees_schema_edits_and_publishes_its_site(): void
    {
        $install = $this->installFor($this->orgId);

        $this->actingAs($this->admin);

        // Ver: trae el esquema de 4 secciones y el contenido vacío.
        $show = $this->getJson('/api/v1/admin/web-connector/my-site')->assertOk();
        $show->assertJsonPath('data.id', $install->id);
        $show->assertJsonCount(4, 'data.schema');
        $show->assertJsonPath('data.is_published', false);
        $this->assertNotEmpty($show->json('data.template_name'));

        // Guardar borrador válido.
        $save = $this->putJson('/api/v1/admin/web-connector/my-site/content', [
            'version' => $show->json('data.version'),
            'content' => [
                'portada' => ['titulo' => 'Hosting Juan', 'subtitulo' => 'Tu web en línea hoy', 'cta_texto' => 'Comprar'],
                'servicios' => ['items' => ['Hosting', 'Dominios']],
            ],
        ])->assertOk();
        $save->assertJsonPath('data.content.portada.titulo', 'Hosting Juan');
        $save->assertJsonPath('data.is_published', false);

        // Guardar solo otra sección NO borra las anteriores (fusión por sección).
        $save2 = $this->putJson('/api/v1/admin/web-connector/my-site/content', [
            'version' => $save->json('data.version'),
            'content' => ['planes' => ['titulo' => 'Nuestros planes']],
        ])->assertOk();
        $save2->assertJsonPath('data.content.planes.titulo', 'Nuestros planes');
        $save2->assertJsonPath('data.content.portada.titulo', 'Hosting Juan');

        // Publicar: copia el borrador a la instantánea pública.
        $publish = $this->postJson('/api/v1/admin/web-connector/my-site/publish', [
            'version' => $save2->json('data.version'),
        ])->assertOk();
        $publish->assertJsonPath('data.is_published', true);
        $this->assertNotNull($publish->json('data.content_published_at'));

        $row = DB::table('site_template_installs')->where('id', $install->id)->first();
        $this->assertStringContainsString('Hosting Juan', (string) $row->published_content);
    }

    public function test_rejects_unknown_section_or_field(): void
    {
        $install = $this->installFor($this->orgId);
        $this->actingAs($this->admin);
        $version = $this->getJson('/api/v1/admin/web-connector/my-site')->json('data.version');

        // Campo desconocido dentro de una sección válida.
        $this->putJson('/api/v1/admin/web-connector/my-site/content', [
            'version' => $version,
            'content' => ['portada' => ['campo_inventado' => 'x']],
        ])->assertStatus(422)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'validation'));

        // Sección desconocida.
        $this->putJson('/api/v1/admin/web-connector/my-site/content', [
            'version' => $version,
            'content' => ['seccion_inexistente' => ['a' => 'b']],
        ])->assertStatus(422);

        // El borrador no se tocó.
        $this->assertSame(0, DB::table('site_template_installs')->where('id', $install->id)->whereRaw("content <> '{}'::jsonb")->count());
    }

    public function test_my_site_is_scoped_to_the_organization(): void
    {
        // Instalación SOLO en otra organización: el admin operador no la ve (404).
        $other = $this->makeOrganization('otra-empresa');
        $this->installFor($other);

        $this->actingAs($this->admin);
        $this->getJson('/api/v1/admin/web-connector/my-site')->assertStatus(404);
    }

    public function test_service_reads_manifest_across_organizations(): void
    {
        // Caso de producción: la versión vive en el operador y la instalación en el inquilino.
        $tenant = $this->makeOrganization('inquilino');
        $install = $this->installFor($tenant);

        $site = app(MySiteService::class);
        app(CurrentOrganization::class)->set($tenant);
        $resolved = $site->currentInstall();
        $this->assertNotNull($resolved);
        $this->assertSame($install->id, $resolved->id);

        $version = $site->version($resolved);
        $this->assertNotNull($version, 'La versión de la plantilla debe leerse aunque esté en otra organización.');
        $this->assertCount(4, $site->schema($version));

        app(CurrentOrganization::class)->set(null);
    }

    /** Crea una marca + instalación de la plantilla publicada en la organización dada. */
    private function installFor(string $organizationId): SiteTemplateInstall
    {
        $entityId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $entityId, 'organization_id' => $organizationId,
            'legal_name' => 'Entidad '.$organizationId, 'tax_id' => (string) random_int(20000000000, 20999999999),
        ]);
        $brandId = (string) Str::uuid();
        DB::table('brands')->insert([
            'id' => $brandId, 'organization_id' => $organizationId, 'code' => 'm-'.substr($brandId, 0, 8),
            'name' => 'Marca', 'default_legal_entity_id' => $entityId, 'status' => 'active', 'locale' => 'es',
        ]);

        $previous = app(CurrentOrganization::class)->idOrNull();
        app(CurrentOrganization::class)->set($organizationId);
        $install = app(SiteTemplateService::class)->createInstall($brandId, $this->version, 'test:'.$brandId);
        app(CurrentOrganization::class)->set($previous);

        return $install;
    }

    private function makeOrganization(string $slug): string
    {
        $id = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $id, 'name' => ucfirst($slug), 'slug' => $slug]);

        return $id;
    }
}
