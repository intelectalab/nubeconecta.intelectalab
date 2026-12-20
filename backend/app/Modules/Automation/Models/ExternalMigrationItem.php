<?php

declare(strict_types=1);

namespace App\Modules\Automation\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cada registro del sistema de origen con su destino: hace la migración
 * reanudable e idempotente (RN-AUT-021) y deja trazabilidad entre el id
 * externo y el nuevo id interno.
 */
class ExternalMigrationItem extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['pending', 'imported', 'skipped', 'error'];

    protected $table = 'external_migration_items';

    protected $fillable = [
        'external_migration_id', 'entity', 'external_id',
        'target_table', 'target_id', 'status', 'error_message', 'payload_sha256',
    ];

    protected $attributes = ['version' => 1, 'status' => 'pending'];

    /** @return BelongsTo<ExternalMigration, ExternalMigrationItem> */
    public function migration(): BelongsTo
    {
        return $this->belongsTo(ExternalMigration::class, 'external_migration_id');
    }
}
