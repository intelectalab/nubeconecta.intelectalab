<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ProposalClauseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->id, 'organization_id' => $c->organization_id, 'kind' => $c->kind, 'title' => $c->title, 'body' => $c->body,
            'tags' => $c->tags, 'is_active' => (bool) $c->is_active, 'sort_order' => $c->sort_order, 'version' => $c->version,
            'created_at' => $c->created_at, 'updated_at' => $c->updated_at, 'created_by' => $c->created_by, 'updated_by' => $c->updated_by,
        ];
    }
}
