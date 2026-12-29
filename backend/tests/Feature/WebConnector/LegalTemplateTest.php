<?php

declare(strict_types=1);

namespace Tests\Feature\WebConnector;

use App\Models\User;
use App\Shared\Organization\CurrentOrganization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Identity\IdentityTestCase;

/** Historia 557: términos, privacidad y reembolsos desde plantilla editable (borrador, sin publicar). */
final class LegalTemplateTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private const BASE = '/api/v1/admin/web-connector/legal-documents';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    private function brand(): string
    {
        $org = (string) app(CurrentOrganization::class)->id();
        $entity = DB::table('legal_entities')->where('organization_id', $org)->value('id')
            ?? $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');

        return $this->postJson('/api/v1/admin/brands', ['code' => 'marca-tpl', 'name' => 'MARCA-TPL', 'portal_domain' => 'portal.marca-tpl.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    public function test_creates_an_editable_terms_draft_prefilled_with_the_tenant_data(): void
    {
        $brand = $this->brand();

        $res = $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(201);
        $res->assertJsonPath('meta.already_exists', false)
            ->assertJsonPath('data.kind', 'terms')
            ->assertJsonCount(1, 'data.versions')
            ->assertJsonPath('data.versions.0.status', 'draft');

        // No se publica: debe revisarlo un abogado antes.
        $this->assertNull($res->json('data.published_version_id'));
        // El cuerpo trae la razón social/RUC del inquilino y el aviso de revisión legal.
        $body = $res->json('data.versions.0.body');
        $this->assertStringContainsString('Entidad SAC', $body);
        $this->assertStringContainsString('20000000001', $body);
        $this->assertStringContainsString('no constituye asesoría legal', $body);
    }

    public function test_is_idempotent_and_does_not_overwrite(): void
    {
        $brand = $this->brand();

        $first = $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(201)->json('data.id');
        $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'terms'])
            ->assertStatus(200)->assertJsonPath('meta.already_exists', true)->assertJsonPath('data.id', $first);

        $this->assertSame(1, DB::table('legal_documents')->where('brand_id', $brand)->where('kind', 'terms')->whereNull('deleted_at')->count());
    }

    public function test_supports_privacy_and_refunds(): void
    {
        $brand = $this->brand();
        $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'privacy'])->assertStatus(201)->assertJsonPath('data.kind', 'privacy');
        $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'refunds'])->assertStatus(201)->assertJsonPath('data.kind', 'refunds');
    }

    public function test_rejects_an_unsupported_kind(): void
    {
        $brand = $this->brand();
        $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'sla'])->assertStatus(422);
    }

    public function test_requires_create_permission(): void
    {
        $brand = $this->brand();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->makeUser([]));
        $this->postJson(self::BASE.'/from-template', ['brand_id' => $brand, 'kind' => 'terms'])->assertStatus(403);
    }
}
