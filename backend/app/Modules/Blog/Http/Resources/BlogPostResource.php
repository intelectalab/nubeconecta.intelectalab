<?php

declare(strict_types=1);

namespace App\Modules\Blog\Http\Resources;

use App\Modules\Blog\Models\BlogPost;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property BlogPost $resource */
final class BlogPostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $post = $this->resource;
        $data = $post->makeHidden(['brand'])->toArray();
        $data['brand'] = $post->relationLoaded('brand') && $post->brand !== null
            ? ['id' => $post->brand->id, 'name' => $post->brand->name]
            : null;

        return $data;
    }
}
