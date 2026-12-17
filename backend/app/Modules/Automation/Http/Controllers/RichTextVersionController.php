<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Contracts\RichTextVersions;
use App\Modules\Automation\Domain\RichTextOwner;
use App\Modules\Automation\Http\Resources\RichTextVersionResource;
use App\Modules\Automation\Models\RichTextVersion;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class RichTextVersionController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.owner_type' => ['sometimes', Rule::in(RichTextOwner::TYPES)],
            'filter.owner_id' => ['sometimes', 'uuid'],
            'filter.field' => ['sometimes', 'string', 'regex:/^[a-z_]+$/'],
            'filter.locale' => ['sometimes', 'string', 'max:10'],
        ]);
        $query = RichTextVersion::query();
        foreach (['owner_type', 'owner_id', 'field', 'locale'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') {
                $query->where($column, $value);
            }
        }

        return CursorPagination::respond($query, $request, ['created_at', 'version_number'], RichTextVersionResource::class);
    }

    public function show(string $id): RichTextVersionResource
    {
        return new RichTextVersionResource(RichTextVersion::query()->findOrFail($id));
    }

    public function restore(Request $request, string $id, RichTextVersions $versions): JsonResponse
    {
        $data = $request->validate(['change_summary' => ['sometimes', 'nullable', 'string', 'max:300']]);
        $source = RichTextVersion::query()->findOrFail($id);
        $created = $versions->saveVersion(
            new RichTextOwner($source->owner_type, $source->owner_id),
            $source->field,
            $source->html,
            $request->user(),
            $source->locale,
            $data['change_summary'] ?? null,
            $source->id,
        );

        return (new RichTextVersionResource(RichTextVersion::query()->findOrFail($created['id'])))->response()->setStatusCode(201);
    }
}
