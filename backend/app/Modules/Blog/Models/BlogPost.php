<?php

declare(strict_types=1);

namespace App\Modules\Blog\Models;

use App\Modules\Brands\Models\Brand;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Entrada del blog de la web comercial (tabla `blog_posts`). */
class BlogPost extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes, TracksVersionAndActor;

    public const STATUSES = ['draft', 'published'];

    protected $table = 'blog_posts';

    protected $fillable = [
        'brand_id', 'author_name', 'title', 'slug', 'excerpt', 'body', 'cover_image_url',
        'status', 'published_at', 'meta_title', 'meta_description', 'locale',
    ];

    protected $attributes = ['locale' => 'es', 'status' => 'draft'];

    /** La tabla no lleva concurrencia optimista (`version`). */
    public function usesVersion(): bool
    {
        return false;
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
