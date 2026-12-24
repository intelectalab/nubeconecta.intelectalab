<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\SiteTemplateSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Autoservicio de «Mi sitio»: el inquilino que todavía NO tiene un sitio elige una
 * plantilla publicada del operador y crea su página (queued, editable y publicable
 * después por su propio ciclo de contenido). Pensado para público general. Un sitio
 * por organización: si ya tiene uno, no puede crear otro (lo edita desde «Mi sitio»).
 */
final class MySiteSelfServiceTest extends IdentityTestCase
{
    private User $admin;

    private string $orgId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->orgId = (string) $this->admin->organization_id;

        app(CurrentOrganization::class)->set($this->orgId);
        $this->seed(SiteTemplateSeeder::class);
        $this->makeBrand($this->orgId);
        $this->actingAs($this->admin);
    }

    public function test_lists_published_templates_and_creates_site_from_one(): void
    {
        // Sin sitio todavía: «Mi sitio» responde 404.
        $this->getJson('/api/v1/admin/web-connector/my-site')->assertStatus(404);

        // Catálogo de diseños disponibles (publicados): trae al menos uno con su versión.
        $list = $this->getJson('/api/v1/admin/web-connector/my-site/templates')->assertOk();
        $this->assertNotEmpty($list->json('data'), 'el seeder publica al menos una plantilla');
        $option = $list->json('data.0');
        $this->assertArrayHasKey('version_id', $option);
        $this->assertArrayHasKey('name', $option);

        // Crear el sitio a partir del diseño elegido: nace en cola y sin publicar.
        $create = $this->postJson('/api/v1/admin/web-connector/my-site', [
            'site_template_version_id' => $option['version_id'],
        ])->assertCreated();
        $create->assertJsonPath('data.status', 'queued');
        $create->assertJsonPath('data.is_published', false);
        $create->assertJsonCount(4, 'data.schema');

        // Ahora «Mi sitio» sí existe y es editable.
        $this->getJson('/api/v1/admin/web-connector/my-site')->assertOk()
            ->assertJsonPath('data.status', 'queued');

        $this->assertNull(app(\App\Shared\Audit\AuditLogger::class)->verify());
    }

    public function test_cannot_create_a_second_site(): void
    {
        $versionId = $this->getJson('/api/v1/admin/web-connector/my-site/templates')->json('data.0.version_id');

        $this->postJson('/api/v1/admin/web-connector/my-site', ['site_template_version_id' => $versionId])->assertCreated();

        // Segundo intento: un sitio por organización.
        $this->assertProblem(
            $this->postJson('/api/v1/admin/web-connector/my-site', ['site_template_version_id' => $versionId]),
            409,
            'site_already_exists',
        );
    }

    public function test_rejects_create_without_a_valid_version(): void
    {
        // Falta el diseño elegido.
        $this->postJson('/api/v1/admin/web-connector/my-site', [])->assertStatus(422);
        // Identificador de versión mal formado.
        $this->postJson('/api/v1/admin/web-connector/my-site', ['site_template_version_id' => 'no-es-uuid'])
            ->assertStatus(422);
    }

    /** Marca mínima en la organización dada (createFromTemplate resuelve la primera marca de la org). */
    private function makeBrand(string $organizationId): void
    {
        $entityId = (string) Str::uuid();
        DB::table('legal_entities')->insert([
            'id' => $entityId, 'organization_id' => $organizationId,
            'legal_name' => 'Entidad '.$organizationId, 'tax_id' => (string) random_int(20000000000, 20999999999),
        ]);
        DB::table('brands')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organizationId, 'code' => 'm-'.Str::random(6),
            'name' => 'Mi Marca', 'default_legal_entity_id' => $entityId, 'status' => 'active', 'locale' => 'es',
        ]);
    }
}
