<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Instantánea diaria de uso de una cuenta inquilina frente a los límites del plan (M-TEN, F3). */
class TenantUsageSnapshot extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'tenant_usage_snapshots';

    protected $fillable = [
        'tenant_account_id', 'snapshot_date', 'active_customers', 'brands',
        'staff_users', 'storage_mb', 'over_limit',
    ];

    protected $attributes = ['version' => 1, 'storage_mb' => 0, 'over_limit' => false];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'active_customers' => 'integer',
            'brands' => 'integer',
            'staff_users' => 'integer',
            'storage_mb' => 'integer',
            'over_limit' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TenantAccount::class, 'tenant_account_id');
    }
}
