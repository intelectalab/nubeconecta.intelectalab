<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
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
 * Bloques de código de «Mi sitio»: el inquilino añade fragmentos de terceros (analítica,
 * píxel, chat, CSS) a SU sitio. Se inyectan solo en el sitio público publicado, nunca en
 * la vista previa ni en el panel. Acceso por la organización de la sesión (sin IDOR).
 */
final class MySiteCodeBlockTest extends IdentityTestCase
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

    public function test_tenant_can_create_list_update_and_delete_code_blocks(): void
    {
        $this->installFor($this->orgId);
        $this->actingAs($this->admin);

        // Crear.
        $create = $this->postJson('/api/v1/admin/web-connector/my-site/code-blocks', [
            'name' => 'Google Analytics',
            'kind' => 'javascript',
            'placement' => 'head',
            'code' => "console.log('ga')",
        ])->assertStatus(201);
        $id = $create->json('data.id');
        $create->assertJsonPath('data.is_active', true);
        $create->assertJsonPath('data.placement', 'head');

        // Listar.
        $this->getJson('/api/v1/admin/web-connector/my-site/code-blocks')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);

        // Editar (control de concurrencia por version).
        $update = $this->patchJson('/api/v1/admin/web-connector/my-site/code-blocks/'.$id, [
            'version' => $create->json('data.version'),
            'name' => 'GA4',
            'kind' => 'javascript',
            'placement' => 'body_end',
            'code' => "console.log('ga4')",
            'is_active' => false,
        ])->assertOk();
        $update->assertJsonPath('data.name', 'GA4');
        $update->assertJsonPath('data.placement', 'body_end');
        $update->assertJsonPath('data.is_active', false);

        // Eliminar.
        $this->deleteJson('/api/v1/admin/web-connector/my-site/code-blocks/'.$id, [
            'version' => $update->json('data.version'),
        ])->assertNoContent();
        $this->assertSame(0, DB::table('site_code_blocks')->count());

        // Auditoría de las tres escrituras.
        $this->assertSame(3, DB::table('audit_events')
            ->whereIn('action', ['site_code_block.created', 'site_code_block.updated', 'site_code_block.deleted'])
            ->count());
    }

    public function test_rejects_user_without_permission(): void
    {
        $this->installFor($this->orgId);

        // Usuario de finanzas de la MISMA organización: no tiene web_connector.site_code_block.*
        $finance = User::factory()->state(['type' => 'staff', 'organization_id' => $this->orgId])->create();
        $role = \App\Modules\Identity\Models\Role::query()->where('code', 'finance')->firstOrFail();
        $finance->roles()->attach($role->id, ['organization_id' => $this->orgId]);

        $this->actingAs($finance->refresh());
        $this->getJson('/api/v1/admin/web-connector/my-site/code-blocks')->assertStatus(403);
        $this->postJson('/api/v1/admin/web-connector/my-site/code-blocks', [
            'name' => 'x', 'kind' => 'javascript', 'placement' => 'head', 'code' => 'x',
        ])->assertStatus(403);
    }

    public function test_code_blocks_are_scoped_to_the_organization(): void
    {
        // Un bloque en la instalación de OTRA organización no debe ser visible ni editable.
        $other = $this->makeOrganization('otra-empresa');
        $otherInstall = $this->installFor($other);
        app(CurrentOrganization::class)->set($other);
        $foreign = app(\App\Modules\WebConnector\Services\SiteCodeBlockService::class)
            ->create($otherInstall, ['name' => 'ajeno', 'kind' => 'css', 'placement' => 'head', 'code' => 'body{}']);
        app(CurrentOrganization::class)->set($this->orgId);

        // El admin operador tiene SU propia instalación, sin bloques.
        $this->installFor($this->orgId);
        $this->actingAs($this->admin);

        // Su lista está vacía (no ve el ajeno).
        $this->getJson('/api/v1/admin/web-connector/my-site/code-blocks')
            ->assertOk()->assertJsonCount(0, 'data');

        // Y no puede editar el ajeno por id (404: no está en su instalación).
        $this->patchJson('/api/v1/admin/web-connector/my-site/code-blocks/'.$foreign->id, [
            'version' => 1, 'name' => 'robo', 'kind' => 'css', 'placement' => 'head', 'code' => 'x',
        ])->assertStatus(404);
    }

    public function test_active_block_renders_only_in_published_site_and_relaxes_csp(): void
    {
        $install = $this->installFor($this->orgId);
        app(CurrentOrganization::class)->set($this->orgId);
        app(\App\Modules\WebConnector\Services\SiteCodeBlockService::class)->create($install, [
            'name' => 'Pixel',
            'kind' => 'javascript',
            'placement' => 'body_end',
            'code' => 'SENTINEL_PIXEL_123',
        ]);

        // Publicar.
        DB::table('site_template_installs')->where('id', $install->id)->update([
            'published_content' => json_encode(['portada' => ['titulo' => 'Mi hosting']]),
            'content_published_at' => now(),
        ]);

        // Sitio público publicado: inyecta el código y relaja la CSP.
        $published = $this->get('/sitio/ver/'.$install->id)->assertOk();
        $published->assertSee('SENTINEL_PIXEL_123', false);
        $csp = $published->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('script-src', (string) $csp);

        // Vista previa firmada: NO inyecta el código (no dispara el píxel en cada previsualización).
        $previewUrl = URL::temporarySignedRoute('sitio.preview', now()->addMinutes(5), ['install' => $install->id]);
        $preview = $this->get($previewUrl)->assertOk();
        $preview->assertDontSee('SENTINEL_PIXEL_123', false);
        $this->assertStringNotContainsString('script-src', (string) $preview->headers->get('Content-Security-Policy'));
    }

    public function test_inactive_block_is_not_injected_and_csp_stays_strict(): void
    {
        $install = $this->installFor($this->orgId);
        app(CurrentOrganization::class)->set($this->orgId);
        $block = app(\App\Modules\WebConnector\Services\SiteCodeBlockService::class)->create($install, [
            'name' => 'Pixel',
            'kind' => 'javascript',
            'placement' => 'body_end',
            'code' => 'SENTINEL_PIXEL_123',
            'is_active' => false,
        ]);
        $this->assertFalse($block->is_active);

        DB::table('site_template_installs')->where('id', $install->id)->update([
            'published_content' => json_encode(['portada' => ['titulo' => 'Mi hosting']]),
            'content_published_at' => now(),
        ]);

        $published = $this->get('/sitio/ver/'.$install->id)->assertOk();
        $published->assertDontSee('SENTINEL_PIXEL_123', false);
        $this->assertStringContainsString("default-src 'none'", (string) $published->headers->get('Content-Security-Policy'));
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
