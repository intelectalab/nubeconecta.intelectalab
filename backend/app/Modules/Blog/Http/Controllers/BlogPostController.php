<?php

declare(strict_types=1);

namespace App\Modules\Blog\Http\Controllers;

use App\Modules\Blog\Http\Resources\BlogPostResource;
use App\Modules\Blog\Models\BlogPost;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Blog de la web comercial: entradas (blog.post.view / blog.post.manage). */
final class BlogPostController
{
    public function __construct(private readonly AuditLogger $audit, private readonly CurrentOrganization $organization) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['sometimes', Rule::in(BlogPost::STATUSES)],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $query = BlogPost::query()->with('brand:id,name');
        $status = $request->input('filter.status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }
        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $query->where(fn ($w) => $w->where('title', 'ilike', "%{$term}%")->orWhere('body', 'ilike', "%{$term}%"));
        }

        return CursorPagination::respond($query, $request, ['created_at', 'updated_at', 'title', 'status', 'published_at'], BlogPostResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->prepare($request->validate($this->rules(false)), null);
        $post = new BlogPost;
        $post->forceFill($data)->save();
        $this->audit->record('blog_post.created', 'blog_post', $post->id, null, $post->refresh()->attributesToArray());

        return (new BlogPostResource($post->load('brand:id,name')))->response()->setStatusCode(201);
    }

    public function show(string $id): BlogPostResource
    {
        return new BlogPostResource(BlogPost::query()->with('brand:id,name')->findOrFail($id));
    }

    public function update(Request $request, string $id): BlogPostResource
    {
        $post = BlogPost::query()->findOrFail($id);
        $before = $post->attributesToArray();
        $post->forceFill($this->prepare($request->validate($this->rules(true, $id)), $post))->save();
        $this->audit->record('blog_post.updated', 'blog_post', $post->id, $before, $post->refresh()->attributesToArray());

        return new BlogPostResource($post->load('brand:id,name'));
    }

    public function destroy(string $id): JsonResponse
    {
        $post = BlogPost::query()->findOrFail($id);
        $before = $post->attributesToArray();
        $post->delete();
        $this->audit->record('blog_post.deleted', 'blog_post', $post->id, $before, ['deleted_at' => $post->deleted_at?->toIso8601String()]);

        return response()->json(null, 204);
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $updating, ?string $ignoreId = null): array
    {
        $org = $this->organization->id();
        $unique = Rule::unique('blog_posts', 'slug')->where('organization_id', $org)->whereNull('deleted_at')->where('locale', 'es');
        if ($ignoreId !== null) {
            $unique->ignore($ignoreId);
        }
        $req = $updating ? 'sometimes' : 'required';

        return [
            'brand_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'author_name' => [$req, 'string', 'max:120'],
            'title' => [$req, 'string', 'max:300'],
            'slug' => [$req, 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', $unique],
            'excerpt' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => [$req, 'string'],
            'cover_image_url' => ['sometimes', 'nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|\/)/i'],
            'status' => ['sometimes', Rule::in(BlogPost::STATUSES)],
            'published_at' => ['sometimes', 'nullable', 'date'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'locale' => ['sometimes', 'string', 'max:10'],
        ];
    }

    /**
     * Al publicar sin fecha se fija ahora; al volver a borrador se conserva la fecha previa solo si existía.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepare(array $data, ?BlogPost $current): array
    {
        $status = $data['status'] ?? $current?->status ?? 'draft';
        if ($status === 'published') {
            $date = array_key_exists('published_at', $data) ? $data['published_at'] : $current?->published_at;
            $data['published_at'] = $date ?? now();
        }

        return $data;
    }
}
