<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Complemento contratado por una cuenta inquilina, con cantidad y vigencia (M-TEN). */
class TenantAddon extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['active', 'ended'];

    protected $table = 'tenant_addons';

    protected $fillable = [
        'tenant_account_id', 'saas_addon_id', 'quantity', 'status', 'starts_at', 'ends_at',
    ];

    protected $attributes = ['version' => 1, 'status' => 'active', 'quantity' => 1];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TenantAccount::class, 'tenant_account_id');
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(SaasAddon::class, 'saas_addon_id');
    }
}
