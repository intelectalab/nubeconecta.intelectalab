<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ficha técnica de un plan de almacenamiento de objetos para reventa (historia 526, RN-INV-016/017). */
final class StoragePlanSpec extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'storage_plan_specs';

    protected $fillable = ['product_id', 'quota_gb', 'max_objects', 'egress_policy', 'egress_included_gb', 'immutable_days', 'min_storage_days', 'region', 'provider_id', 'provider_plan_ref'];

    protected $attributes = ['version' => 1, 'egress_policy' => 'metered'];

    protected function casts(): array
    {
        return [
            'quota_gb' => 'integer', 'max_objects' => 'integer', 'egress_included_gb' => 'integer',
            'immutable_days' => 'integer', 'min_storage_days' => 'integer', 'version' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
