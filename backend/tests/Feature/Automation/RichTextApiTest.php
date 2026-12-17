<?php

declare(strict_types=1);

namespace Tests\Feature\Automation;

use App\Modules\Automation\Contracts\RichTextVersions;
use App\Modules\Automation\Domain\RichTextOwner;
use App\Modules\Automation\Models\RichTextVersion;
use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** API del editor enriquecido (M-AUT, fase 2). */
final class RichTextApiTest extends IdentityTestCase
{
    private function opOrg(): void
    {
        app(CurrentOrganization::class)->set((string) Organization::query()->operators()->orderBy('created_at')->value('id'));
    }

    public function test_sanitize_returns_clean_html_and_removed(): void
    {
        $this->actingAs($this->makeUser(['admin'], mfa: true));

        $r = $this->postJson('/api/v1/admin/rich-text/sanitize', [
            'html' => '<p onclick="x()">Hola {{ customer.name }} {{ nope.var }}</p><script>alert(1)</script>',
            'context' => 'notification',
        ])->assertOk();

        $this->assertStringNotContainsString('<script', $r->json('data.html'));
        $this->assertStringNotContainsString('onclick', $r->json('data.html'));
        $this->assertSame(hash('sha256', $r->json('data.html')), $r->json('data.html_sha256'));
        $kinds = collect($r->json('data.removed'))->pluck('kind')->all();
        $this->assertContains('tag', $kinds);
        $this->assertContains('attribute', $kinds);
        $this->assertContains('unknown_variable', $kinds);
    }

    public function test_preview_resolves_known_variables_and_reports_missing(): void
    {
        $this->actingAs($this->makeUser(['admin'], mfa: true));

        $r = $this->postJson('/api/v1/admin/rich-text/preview', [
            'html' => '<p>{{ customer.name }} {{ bogus.key }}</p><script>x</script>',
            'context' => 'notification',
        ])->assertOk();

        $this->assertStringNotContainsString('{{ customer.name }}', $r->json('data.html'));
        $this->assertStringNotContainsString('<script', $r->json('data.html'));
        $this->assertSame(['bogus.key'], $r->json('data.missing_variables'));
    }

    public function test_variables_list_by_context(): void
    {
        $this->actingAs($this->makeUser(['admin'], mfa: true));

        $keys = collect($this->getJson('/api/v1/admin/rich-text/variables?context=complaint_response')->assertOk()->json('data'))->pluck('key');
        $this->assertTrue($keys->contains('complaint.code'));
        $this->assertFalse($keys->contains('invoice.total'));
        $this->getJson('/api/v1/admin/rich-text/variables?context=otro')->assertStatus(422);
    }

    public function test_image_upload_requires_alt_and_image_mime(): void
    {
        Storage::fake('local');
        config(['hub.files.disk' => 'local']);
        $this->actingAs($this->makeUser(['admin'], mfa: true));

        $this->postJson('/api/v1/admin/rich-text/images', ['file' => UploadedFile::fake()->image('a.png')])->assertStatus(422);
        $this->postJson('/api/v1/admin/rich-text/images', ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'alt' => 'x'])->assertStatus(422);
        $this->postJson('/api/v1/admin/rich-text/images', ['file' => UploadedFile::fake()->image('a.png'), 'alt' => 'Logo'])
            ->assertCreated()->assertJsonPath('data.alt', 'Logo')->assertJsonPath('data.mime_type', 'image/png');
    }

    public function test_versions_list_filters_by_owner_and_restore_creates_new_version(): void
    {
        $this->opOrg();
        $admin = $this->makeUser(['admin'], mfa: true);
        $svc = app(RichTextVersions::class);
        $ownerA = new RichTextOwner('kb_article', (string) Str::uuid());
        $ownerB = new RichTextOwner('kb_article', (string) Str::uuid());
        $v1 = $svc->saveVersion($ownerA, 'body', '<p>Uno</p>', $admin);
        $svc->saveVersion($ownerA, 'body', '<p>Dos</p>', $admin);
        $svc->saveVersion($ownerB, 'body', '<p>Ajeno</p>', $admin);
        $this->actingAs($admin);

        $list = $this->getJson("/api/v1/admin/rich-text-versions?filter[owner_type]=kb_article&filter[owner_id]={$ownerA->id}&filter[field]=body")->assertOk();
        $this->assertCount(2, $list->json('data'));
        $this->assertSame([$ownerA->id], array_values(array_unique(array_column($list->json('data'), 'owner_id'))));

        $r = $this->postJson("/api/v1/admin/rich-text-versions/{$v1['id']}/restore", ['change_summary' => 'volver'])->assertCreated();
        $this->assertSame(3, $r->json('data.version_number'));
        $this->assertSame($v1['id'], $r->json('data.restored_from_id'));
        $this->assertSame('<p>Uno</p>', $r->json('data.html'));
        $this->assertSame(3, RichTextVersion::query()->where('owner_id', $ownerA->id)->count());
    }

    public function test_permissions_are_enforced(): void
    {
        $this->opOrg();
        $admin = $this->makeUser(['admin']);
        $v = app(RichTextVersions::class)->saveVersion(new RichTextOwner('product', (string) Str::uuid()), 'description', '<p>x</p>', $admin);

        // Sin automation.rich_text.* → 403 en todo el editor.
        $this->actingAs($this->makeUser(['external_accountant'], mfa: true));
        $this->postJson('/api/v1/admin/rich-text/sanitize', ['html' => '<p>x</p>', 'context' => 'notification'])->assertForbidden();
        $this->getJson('/api/v1/admin/rich-text/variables?context=notification')->assertForbidden();
        $this->getJson('/api/v1/admin/rich-text-versions')->assertForbidden();

        // sales ve versiones pero no restaura (solo admin y documentation).
        $this->actingAs($this->makeUser(['sales'], mfa: true));
        $this->postJson('/api/v1/admin/rich-text/sanitize', ['html' => '<p>x</p>', 'context' => 'notification'])->assertOk();
        $this->getJson('/api/v1/admin/rich-text-versions')->assertOk();
        $this->postJson("/api/v1/admin/rich-text-versions/{$v['id']}/restore", [])->assertForbidden();
    }

    public function test_versions_are_isolated_by_organization(): void
    {
        $this->opOrg();
        $admin = $this->makeUser(['admin'], mfa: true);
        $ownerId = (string) Str::uuid();
        $mine = app(RichTextVersions::class)->saveVersion(new RichTextOwner('kb_article', $ownerId), 'body', '<p>mía</p>', $admin);

        // Versión de otra organización (inserción directa, sin scope).
        $otherOrg = (string) Str::uuid();
        DB::table('organizations')->insert(['id' => $otherOrg, 'name' => 'Otra', 'kind' => 'tenant', 'slug' => 'otra-'.substr($otherOrg, 0, 6)]);
        $foreign = (string) Str::uuid();
        $html = '<p>ajena</p>';
        DB::table('rich_text_versions')->insert([
            'id' => $foreign, 'organization_id' => $otherOrg, 'owner_type' => 'kb_article', 'owner_id' => $ownerId,
            'field' => 'body', 'locale' => 'es', 'version_number' => 1, 'html' => $html, 'html_sha256' => hash('sha256', $html),
            'sanitizer_profile' => 'x', 'author_id' => $admin->id,
        ]);

        $this->actingAs($admin);
        $ids = collect($this->getJson("/api/v1/admin/rich-text-versions?filter[owner_id]={$ownerId}")->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$mine['id']], $ids);
        $this->getJson("/api/v1/admin/rich-text-versions/{$foreign}")->assertNotFound();
        $this->postJson("/api/v1/admin/rich-text-versions/{$foreign}/restore", [])->assertNotFound();
    }
}
