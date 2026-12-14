<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Services\SiteTemplateService;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\SiteTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Renderizado del sitio del inquilino (fase 2): la vista previa del borrador va tras una
 * URL firmada; el sitio público solo responde si ya se publicó.
 */
final class SiteRenderTest extends IdentityTestCase
{
    private string $orgId;

    private SiteTemplateInstall $install;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orgId = (string) DB::table('organizations')->orderBy('created_at')->value('id');

        app(CurrentOrganization::class)->set($this->orgId);
        $this->seed(SiteTemplateSeeder::class);
        $version = SiteTemplateVersion::query()->where('status', 'published')->firstOrFail();

        $entityId = (string) Str::uuid();
        DB::table('legal_entities')->insert(['id' => $entityId, 'organization_id' => $this->orgId, 'legal_name' => 'E', 'tax_id' => '20100000001']);
        $brandId = (string) Str::uuid();
        DB::table('brands')->insert(['id' => $brandId, 'organization_id' => $this->orgId, 'code' => 'marca-x', 'name' => 'Hosting Equis', 'default_legal_entity_id' => $entityId, 'status' => 'active', 'locale' => 'es']);

        $this->install = app(SiteTemplateService::class)->createInstall($brandId, $version, 'render-test');
    }

    public function test_preview_requires_a_valid_signature_and_renders_the_draft(): void
    {
        $this->install->forceFill(['content' => ['portada' => ['titulo' => 'Borrador Secreto']]])->save();

        // Sin firma: 403.
        $this->get("/sitio/preview/{$this->install->id}")->assertStatus(403);

        // Con URL firmada: 200 con el contenido del borrador y marca de "no indexar".
        $signed = URL::temporarySignedRoute('sitio.preview', now()->addHour(), ['install' => $this->install->id]);
        $res = $this->get($signed)->assertOk();
        $res->assertSee('Borrador Secreto');
        $res->assertSee('Hosting Equis');
        $this->assertStringContainsString('noindex', (string) $res->headers->get('X-Robots-Tag'));
    }

    public function test_public_site_is_404_until_published_then_renders_the_published_snapshot(): void
    {
        // Sin publicar: 404.
        $this->get("/sitio/ver/{$this->install->id}")->assertStatus(404);

        // Publicado: 200 con la instantánea publicada (no el borrador).
        $this->install->forceFill([
            'content' => ['portada' => ['titulo' => 'Borrador Nuevo']],
            'published_content' => ['portada' => ['titulo' => 'Sitio Publicado']],
        ])->save();

        $res = $this->get("/sitio/ver/{$this->install->id}")->assertOk();
        $res->assertSee('Sitio Publicado');
        $res->assertDontSee('Borrador Nuevo');
    }
}
