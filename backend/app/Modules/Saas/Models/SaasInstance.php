<?php

declare(strict_types=1);

namespace App\Modules\Saas\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Instancia de un cliente sobre una plataforma SaaS (o independiente). */
class SaasInstance extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes, TracksVersionAndActor;

    protected $table = 'saas_instances';
    protected $fillable = ['saas_platform_id', 'service_id', 'customer_id', 'resource_id', 'product_kind', 'url', 'domain_id', 'server_id', 'hosting_account_id', 'app_version', 'users_limit', 'users_active', 'storage_limit_mb', 'storage_used_mb', 'plugins', 'renewal_date', 'institution'];
    protected $attributes = ['version' => 1, 'status' => 'active', 'plugins' => '[]'];
    protected function casts(): array
    {
        return ['version' => 'integer', 'users_limit' => 'integer', 'users_active' => 'integer', 'storage_limit_mb' => 'integer', 'storage_used_mb' => 'integer', 'plugins' => 'array', 'renewal_date' => 'date:Y-m-d'];
    }
    public function platform(): BelongsTo { return $this->belongsTo(SaasPlatform::class, 'saas_platform_id'); }
}
