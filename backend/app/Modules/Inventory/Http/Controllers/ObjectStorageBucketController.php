<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Http\Resources\ObjectStorageBucketResource;
use App\Modules\Inventory\Models\ObjectStorageBucket;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inventario de buckets de almacenamiento de objetos (historia 526): solo lectura.
 * Los buckets se crean al aprovisionar un servicio o se concilian por sincronización
 * (ObjectStorageSyncService), nunca a mano desde el panel.
 */
final class ObjectStorageBucketController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $query = ObjectStorageBucket::query()->with('resource');
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where('bucket_name', 'ilike', "%$q%");
        }

        return CursorPagination::respond($query, $request, ['created_at', 'bucket_name'], ObjectStorageBucketResource::class);
    }

    public function show(string $id): ObjectStorageBucketResource
    {
        return new ObjectStorageBucketResource(ObjectStorageBucket::query()->with('resource')->findOrFail($id));
    }
}
