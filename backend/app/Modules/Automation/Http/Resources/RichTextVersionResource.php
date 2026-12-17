<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RichTextVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'owner_type' => $this->owner_type,
            'owner_id' => $this->owner_id,
            'field' => $this->field,
            'locale' => $this->locale,
            'version_number' => $this->version_number,
            'html' => $this->html,
            'html_sha256' => $this->html_sha256,
            'sanitizer_profile' => $this->sanitizer_profile,
            'change_summary' => $this->change_summary,
            'restored_from_id' => $this->restored_from_id,
            'author_id' => $this->author_id,
            'created_at' => $this->created_at,
            'created_by' => $this->created_by,
        ];
    }
}
