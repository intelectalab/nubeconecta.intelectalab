<?php

declare(strict_types=1);

namespace Tests\Feature\Automation;

use App\Modules\Automation\Contracts\RichTextVersions;
use App\Modules\Automation\Domain\RichTextOwner;
use App\Modules\Automation\Models\RichTextVersion;
use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** Editor enriquecido común (M-AUT, fase 1): saneado único y versiones de solo inserción. */
final class RichTextVersionTest extends IdentityTestCase
{
    private function opOrg(): void
    {
        app(CurrentOrganization::class)->set((string) Organization::query()->operators()->orderBy('created_at')->value('id'));
    }

    public function test_malicious_html_is_sanitized_before_storing(): void
    {
        $this->opOrg();
        $actor = $this->makeUser(['admin']);
        $owner = new RichTextOwner('kb_article', (string) Str::uuid());

        $raw = '<p onclick="x()">Hola <strong>mundo</strong></p><script>alert(1)</script>'
            .'<a href="javascript:alert(1)">mal</a> <a href="https://ok.test" onmouseover="y()">bien</a>'
            .'<img src="https://externo.test/a.png"><img src="/files/1.png" alt="ok" style="x:y">'
            .'<p>texto onclick=algo y javascript:x</p>';
        $v = app(RichTextVersions::class)->saveVersion($owner, 'body', $raw, $actor);

        $this->assertSame(1, $v['version_number']);
        foreach (['<script', 'onclick=', 'onmouseover', 'javascript:', 'externo.test', 'style='] as $bad) {
            $this->assertStringNotContainsStringIgnoringCase($bad, $v['html']);
        }
        $this->assertStringContainsString('<strong>mundo</strong>', $v['html']);
        $this->assertStringContainsString('href="https://ok.test"', $v['html']);
        $this->assertStringContainsString('src="/files/1.png"', $v['html']);
        $this->assertNotEmpty($v['removed']);

        $row = RichTextVersion::findOrFail($v['id']);
        $this->assertSame(hash('sha256', $row->html), $row->html_sha256);
        $this->assertSame($actor->id, $row->author_id);
        $this->assertTrue(DB::table('audit_events')->where('action', 'automation.rich_text_version.created')->where('entity_id', $row->id)->exists());
    }

    public function test_versions_increment_and_are_insert_only(): void
    {
        $this->opOrg();
        $actor = $this->makeUser(['admin']);
        $svc = app(RichTextVersions::class);
        $owner = new RichTextOwner('web_form', (string) Str::uuid());

        $a = $svc->saveVersion($owner, 'success_message', '<p>Uno</p>', $actor);
        $b = $svc->saveVersion($owner, 'success_message', '<p>Uno</p>', $actor);
        $other = $svc->saveVersion($owner, 'description', '<p>Otro campo</p>', $actor);
        $this->assertSame([1, 2, 1], [$a['version_number'], $b['version_number'], $other['version_number']]);

        $row = RichTextVersion::findOrFail($a['id']);
        $row->html = '<p>cambiado</p>';
        $this->expectException(\LogicException::class);
        $row->save();
    }

    public function test_delete_and_raw_update_are_rejected(): void
    {
        $this->opOrg();
        $actor = $this->makeUser(['admin']);
        $v = app(RichTextVersions::class)->saveVersion(new RichTextOwner('product', (string) Str::uuid()), 'description', '<p>x</p>', $actor);

        try {
            RichTextVersion::findOrFail($v['id'])->delete();
            $this->fail('El modelo debe rechazar delete.');
        } catch (\LogicException) {
        }
        // La base también lo impide (trigger hub_forbid_mutation).
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('rich_text_versions')->where('id', $v['id'])->update(['change_summary' => 'x']);
    }

    public function test_owner_type_is_validated_and_org_scope_isolates(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        try {
            new RichTextOwner('invoice', (string) Str::uuid());
        } finally {
            $this->opOrg();
            $actor = $this->makeUser(['admin']);
            $v = app(RichTextVersions::class)->saveVersion(new RichTextOwner('kb_article', (string) Str::uuid()), 'body', '<p>a</p>', $actor);
            $other = Organization::query()->create(['name' => 'Otra org', 'slug' => 'otra-rt', 'is_operator' => false, 'kind' => 'tenant']);
            app(CurrentOrganization::class)->set($other->id);
            $this->assertNull(RichTextVersion::find($v['id']));
        }
    }
}
