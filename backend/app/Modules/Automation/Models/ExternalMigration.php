<?php

declare(strict_types=1);

namespace App\Modules\Automation\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Migración desde otro sistema de hosting (AUT, docs/00 §28; máquina de estados 35).
 * organization_id = organización que RECIBE los datos (scope por organización).
 */
class ExternalMigration extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const SOURCE_SYSTEMS = ['whmcs', 'blesta', 'boxbilling', 'hostbill', 'clientexec', 'whm', 'custom_api', 'csv'];
    public const SOURCE_KINDS = ['database_dump', 'api', 'csv_bundle'];
    public const ENTITIES = ['customers', 'contacts', 'products', 'services', 'domains', 'invoices', 'payments', 'tickets'];
    public const STATUSES = ['draft', 'analyzing', 'mapped', 'dry_run_ready', 'importing', 'completed', 'failed', 'cancelled'];

    protected $table = 'external_migrations';

    protected $fillable = [
        'tenant_account_id', 'source_system', 'source_kind', 'source_version',
        'file_id', 'credentials_secret_id', 'entities', 'mapping', 'counts',
        'status', 'report_file_id', 'error_message', 'started_at', 'finished_at',
    ];

    protected $attributes = ['version' => 1, 'status' => 'draft'];

    protected function casts(): array
    {
        return [
            'entities' => 'array',
            'mapping' => 'array',
            'counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return HasMany<ExternalMigrationItem> */
    public function items(): HasMany
    {
        return $this->hasMany(ExternalMigrationItem::class);
    }
}
