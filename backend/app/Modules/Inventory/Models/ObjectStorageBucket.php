<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Detalle de un bucket de almacenamiento de objetos (historia 526). Extiende
 * resources(type='storage') por resource_id, como Server/HostingNode: el estado,
 * el proveedor y la sincronización viven en resources; aquí van cuota, uso,
 * inmutabilidad y política de egreso.
 */
class ObjectStorageBucket extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'object_storage_buckets';

    protected $fillable = ['resource_id', 'bucket_name', 'region', 'quota_bytes', 'used_bytes', 'object_count', 'immutable_days', 'egress_policy', 'usage_synced_at'];

    protected $attributes = ['used_bytes' => 0, 'object_count' => 0, 'version' => 1];

    protected function casts(): array
    {
        return [
            'quota_bytes' => 'integer', 'used_bytes' => 'integer', 'object_count' => 'integer',
            'immutable_days' => 'integer', 'usage_synced_at' => 'datetime', 'version' => 'integer',
        ];
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }
}
