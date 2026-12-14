<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Plantillas de sitio WordPress (web_connector.site_template*, M-WCN §15): biblioteca,
 * versiones (una sola publicada), e instalación por marca con vista previa y publicación
 * (crea el sitio en wp_sites). Modo manual: el aprovisionamiento en vivo es externo.
 */
final class SiteTemplatesTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const BASE = '/api/v1/admin/web-connector/site-templates';

    private const INSTALLS = '/api/v1/admin/web-connector/site-template-installs';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    private function brand(string $code = 'marca-st'): string
    {
        $entity = DB::table('legal_entities')->value('id') ?? $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');

        return $this->postJson('/api/v1/admin/brands', ['code' => $code, 'name' => strtoupper($code), 'portal_domain' => "portal.{$code}.test", 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    /** Crea plantilla + versión en borrador y la publica; devuelve [templateId, versionId, version]. */
    private function publishedTemplate(string $code = 'tpl-smb'): array
    {
        $create = $this->postJson(self::BASE, ['code' => $code, 'name' => 'Plantilla PYME', 'segment' => 'smb_b2b'])
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $create->json('data.id');
        $v = $this->postJson(self::BASE."/{$id}/versions", ['version_label' => 'v1', 'manifest' => ['pages' => ['home']], 'changelog' => 'Inicial'])
            ->assertCreated()->json('meta.version_id');
        $vrow = collect($this->getJson(self::BASE."/{$id}")->json('data.versions'))->firstWhere('id', $v);
        $this->postJson(self::BASE."/{$id}/versions/{$v}/publish", ['version' => $vrow['version']])
            ->assertOk()->assertJsonPath('data.status', 'published');

        return [$id, $v, $vrow['version']];
    }

    public function test_only_one_published_version_per_template(): void
    {
        [$id, $v1] = $this->publishedTemplate();

        // Segunda versión y su publicación reemplaza a la primera.
        $v2 = $this->postJson(self::BASE."/{$id}/versions", ['version_label' => 'v2'])->assertCreated()->json('meta.version_id');
        $v2row = collect($this->getJson(self::BASE."/{$id}")->json('data.versions'))->firstWhere('id', $v2);
        $this->postJson(self::BASE."/{$id}/versions/{$v2}/publish", ['version' => $v2row['version']])->assertOk();

        $versions = collect($this->getJson(self::BASE."/{$id}")->json('data.versions'));
        $this->assertSame('superseded', $versions->firstWhere('id', $v1)['status']);
        $this->assertSame('published', $versions->firstWhere('id', $v2)['status']);
        $this->assertSame(1, $versions->where('status', 'published')->count(), 'una sola versión vigente');
        $this->assertNull(app(\App\Shared\Audit\AuditLogger::class)->verify());
    }

    public function test_install_requires_published_version(): void
    {
        $brand = $this->brand('marca-draft');
        // Plantilla con solo un borrador (sin publicar).
        $id = $this->postJson(self::BASE, ['code' => 'tpl-draft', 'name' => 'Borrador', 'segment' => 'agency'])->assertCreated()->json('data.id');
        $draft = $this->postJson(self::BASE."/{$id}/versions", ['version_label' => 'v1'])->assertCreated()->json('meta.version_id');

        $this->assertProblem($this->postJson(self::INSTALLS, ['brand_id' => $brand, 'site_template_version_id' => $draft]), 422, 'validation_failed');
    }

    public function test_full_install_flow_publishes_site_url(): void
    {
        $brand = $this->brand('marca-ok');
        [, $v] = $this->publishedTemplate('tpl-ok');

        // Instala (queued) → provisioning → preview_ready.
        $install = $this->postJson(self::INSTALLS, ['brand_id' => $brand, 'site_template_version_id' => $v])
            ->assertCreated()->assertJsonPath('data.status', 'queued');
        $iid = $install->json('data.id');
        $iver = $install->json('data.version');

        $prov = $this->patchJson(self::INSTALLS."/{$iid}", ['version' => $iver, 'status' => 'provisioning'])
            ->assertOk()->assertJsonPath('data.status', 'provisioning')->assertJsonPath('data.attempts', 1);
        $prev = $this->patchJson(self::INSTALLS."/{$iid}", ['version' => $prov->json('data.version'), 'status' => 'preview_ready', 'preview_url' => 'https://preview.marca-ok.test'])
            ->assertOk()->assertJsonPath('data.status', 'preview_ready');

        // Publicar fija la URL del sitio (sin WordPress: no se crea wp_sites ni token).
        $pub = $this->postJson(self::INSTALLS."/{$iid}/publish", [
            'version' => $prev->json('data.version'), 'base_url' => 'https://www.marca-ok.test', 'site_name' => 'Sitio Marca OK',
        ])->assertCreated()->assertJsonPath('data.status', 'published');
        $this->assertSame('https://www.marca-ok.test', $pub->json('meta.published_url'));
        $this->assertSame('https://www.marca-ok.test', $pub->json('data.published_url'));
        $this->assertDatabaseMissing('wp_sites', ['base_url' => 'https://www.marca-ok.test']);

        // Una URL ya publicada no se puede reutilizar en otra instalación.
        $brand2 = $this->brand('marca-ok2');
        [, $v2] = $this->publishedTemplate('tpl-ok2');
        $i2 = $this->postJson(self::INSTALLS, ['brand_id' => $brand2, 'site_template_version_id' => $v2])->assertCreated();
        $i2id = $i2->json('data.id');
        $p2 = $this->patchJson(self::INSTALLS."/{$i2id}", ['version' => $i2->json('data.version'), 'status' => 'provisioning'])->assertOk();
        $p3 = $this->patchJson(self::INSTALLS."/{$i2id}", ['version' => $p2->json('data.version'), 'status' => 'preview_ready'])->assertOk();
        $this->assertProblem($this->postJson(self::INSTALLS."/{$i2id}/publish", [
            'version' => $p3->json('data.version'), 'base_url' => 'https://www.marca-ok.test',
        ]), 422, 'validation_failed');

        $this->assertNull(app(\App\Shared\Audit\AuditLogger::class)->verify());
    }

    public function test_feature_disabled_blocks_install(): void
    {
        $brand = $this->brand('marca-off');
        [, $v] = $this->publishedTemplate('tpl-off');
        $this->setSetting('web_connector.site_templates.enabled', false);

        $this->assertProblem($this->postJson(self::INSTALLS, ['brand_id' => $brand, 'site_template_version_id' => $v]), 403, 'forbidden');
    }

    public function test_sales_cannot_manage_templates_but_can_see_installs(): void
    {
        $sales = $this->makeUser(['sales'], mfa: true);
        $this->actingAs($sales);

        // Gestión de plantillas es solo-admin.
        $this->assertProblem($this->postJson(self::BASE, ['code' => 'tpl-x', 'name' => 'X', 'segment' => 'smb_b2b']), 403, 'forbidden');
        // Pero sí ve la bandeja de instalaciones.
        $this->getJson(self::INSTALLS)->assertOk();
    }
}
