<?php

declare(strict_types=1);

namespace Tests\Feature\Blog;

use App\Modules\Blog\Models\BlogPost;
use App\Modules\Identity\Models\Organization;
use App\Shared\Organization\CurrentOrganization;
use Tests\Feature\Identity\IdentityTestCase;

/** Blog de la web comercial (Fase 3): CRUD admin y lectura pública en Blade. */
final class BlogTest extends IdentityTestCase
{
    private function makePost(string $title, string $slug, string $status, string $body = '<p>Hola</p>', ?string $publishedAt = 'now'): BlogPost
    {
        $p = new BlogPost;
        $p->forceFill([
            'author_name' => 'Equipo NubeConecta', 'title' => $title, 'slug' => $slug, 'excerpt' => 'Resumen de '.$title,
            'body' => $body, 'status' => $status,
            'published_at' => $status === 'published' ? ($publishedAt === 'now' ? now()->subMinute() : $publishedAt) : null,
        ])->save();

        return $p;
    }

    private function actAs(\App\Models\User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    private function asOperator(): void
    {
        $id = (string) Organization::query()->operators()->orderBy('created_at')->value('id');
        app(CurrentOrganization::class)->set($id);
    }

    /** Navegación web normal (HTML), no SPA/JSON. */
    private function asVisitor(): void
    {
        $this->withoutVite();
        $this->withHeaders(['Accept' => 'text/html', 'Origin' => null, 'Referer' => null]);
        $this->asOperator();
    }

    public function test_admin_can_create_update_and_delete_posts(): void
    {
        $this->actAs($this->makeUser(['admin'], mfa: true));

        $id = $this->postJson('/api/v1/admin/blog-posts', [
            'title' => 'Novedades de diciembre', 'slug' => 'novedades-diciembre', 'author_name' => 'Ana', 'body' => '<p>Texto</p>',
            'excerpt' => '', 'meta_title' => '', 'cover_image_url' => '',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.published_at', null)->json('data.id');

        $this->postJson('/api/v1/admin/blog-posts', ['title' => 'Otra', 'slug' => 'novedades-diciembre', 'author_name' => 'Ana', 'body' => 'x'])->assertStatus(422);

        $published = $this->patchJson("/api/v1/admin/blog-posts/{$id}", ['status' => 'published'])->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertNotNull($published->json('data.published_at'));

        $this->getJson('/api/v1/admin/blog-posts?q=Novedades')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/admin/blog-posts?filter[status]=draft')->assertOk()->assertJsonCount(0, 'data');

        $this->deleteJson("/api/v1/admin/blog-posts/{$id}")->assertNoContent();
        $this->getJson("/api/v1/admin/blog-posts/{$id}")->assertNotFound();
    }

    public function test_user_without_permission_gets_403_and_other_org_posts_are_hidden(): void
    {
        $noPerm = $this->makeUser(['finance'], mfa: true);
        $admin = $this->makeUser(['admin'], mfa: true);
        $other = Organization::query()->create(['name' => 'Otra org', 'slug' => 'otra-org', 'is_operator' => false, 'kind' => 'tenant']);
        app(CurrentOrganization::class)->set($other->id);
        $foreign = $this->makePost('Ajena', 'ajena', 'published');

        $this->actAs($noPerm);
        $this->getJson('/api/v1/admin/blog-posts')->assertForbidden();
        $this->postJson('/api/v1/admin/blog-posts', ['title' => 'X', 'slug' => 'x', 'author_name' => 'A', 'body' => 'b'])->assertForbidden();

        $this->actAs($admin);
        $this->getJson("/api/v1/admin/blog-posts/{$foreign->id}")->assertNotFound();
        $this->getJson('/api/v1/admin/blog-posts')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_public_blog_lists_only_published_posts(): void
    {
        $this->asOperator();
        $this->makePost('Entrada visible', 'visible', 'published');
        $this->makePost('Entrada en borrador', 'borrador', 'draft');
        $this->makePost('Entrada futura', 'futura', 'published', publishedAt: now()->addDay()->toDateTimeString());
        $this->asVisitor();

        $html = $this->get('/blog')->assertOk()->getContent();
        $this->assertStringContainsString('Entrada visible', $html);
        $this->assertStringNotContainsString('Entrada en borrador', $html);
        $this->assertStringNotContainsString('Entrada futura', $html);

        $this->get('/blog?q=zzzz-nada')->assertOk()->assertSee('No encontramos resultados');
    }

    public function test_public_post_detail_has_seo_and_404_for_draft_or_missing(): void
    {
        $this->asOperator();
        $p = $this->makePost('Entrada visible', 'visible', 'published');
        $p->forceFill(['meta_title' => 'Título SEO propio', 'meta_description' => 'Descripción SEO propia'])->save();
        $this->makePost('Entrada en borrador', 'borrador', 'draft');
        $this->asVisitor();

        $html = $this->get('/blog/visible')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Título SEO propio', $html);
        $this->assertStringContainsString('content="Descripción SEO propia"', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/blog/visible').'">', $html);

        $this->get('/blog/borrador')->assertNotFound();
        $this->get('/blog/no-existe')->assertNotFound();
    }

    public function test_post_body_is_sanitized(): void
    {
        $this->asOperator();
        $this->makePost('Peligrosa', 'peligrosa', 'published', '<p onclick="x()">Texto</p><script>alert(1)</script><a href="javascript:alert(2)" onclick="y()">mal</a><a href="https://ok.example/a">bien</a>');
        $this->asVisitor();

        $html = $this->get('/blog/peligrosa')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('href="https://ok.example/a"', $html);
    }
}
