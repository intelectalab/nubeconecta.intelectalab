<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Http\Resources\StoragePlanSpecResource;
use App\Modules\Catalog\Models\Product;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Administra la ficha 1-a-1 de plan de almacenamiento de objetos de cada producto (historia 526, RN-INV-016/017). */
final class StorageSpecController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(string $id): StoragePlanSpecResource
    {
        $product = Product::query()->findOrFail($id);

        return new StoragePlanSpecResource($product->storageSpec()->firstOrFail());
    }

    public function upsert(Request $request, string $id): JsonResponse|StoragePlanSpecResource
    {
        $product = Product::query()->findOrFail($id);
        $spec = $product->storageSpec()->first();
        $create = $spec === null;
        $required = $create ? 'required' : 'sometimes';
        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate([
            'version' => [$create ? 'prohibited' : 'required', 'integer', 'min:1'],
            'quota_gb' => [$required, 'integer', 'gt:0'],
            'max_objects' => ['sometimes', 'nullable', 'integer', 'gt:0'],
            'egress_policy' => ['sometimes', Rule::in(['free', 'free_to_partners', 'free_up_to_storage', 'metered'])],
            'egress_included_gb' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'immutable_days' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'min_storage_days' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'region' => ['sometimes', 'nullable', 'string'],
            'provider_id' => [$required, 'uuid', Rule::exists('providers', 'id')->where('organization_id', $org)],
            'provider_plan_ref' => ['sometimes', 'nullable', 'string'],
        ]);
        if ($create) {
            $data['egress_policy'] ??= 'metered';
        }

        $saved = DB::transaction(function () use ($product, $spec, $data, $create) {
            if ($create) {
                $model = $product->storageSpec()->create($this->fields($data));
                $this->audit->record('storage_plan_spec.created', 'storage_plan_spec', $model->id, null, $model->attributesToArray());

                return $model;
            }
            VersionGuard::check($spec, $data['version']);
            $before = $spec->attributesToArray();
            $spec->fill($this->fields($data))->save();
            $this->audit->record('storage_plan_spec.updated', 'storage_plan_spec', $spec->id, $before, $spec->refresh()->attributesToArray());

            return $spec;
        });

        return $create
            ? (new StoragePlanSpecResource($saved))->response()->setStatusCode(201)
            : new StoragePlanSpecResource($saved);
    }

    public function destroy(string $id): Response
    {
        $product = Product::query()->findOrFail($id);
        $spec = $product->storageSpec()->firstOrFail();
        DB::transaction(function () use ($spec): void {
            $before = $spec->attributesToArray();
            $spec->delete();
            $this->audit->record('storage_plan_spec.deleted', 'storage_plan_spec', $spec->id, $before, null);
        });

        return response()->noContent();
    }

    private function fields(array $data): array
    {
        return array_intersect_key($data, array_flip(['quota_gb', 'max_objects', 'egress_policy', 'egress_included_gb', 'immutable_days', 'min_storage_days', 'region', 'provider_id', 'provider_plan_ref']));
    }
}
