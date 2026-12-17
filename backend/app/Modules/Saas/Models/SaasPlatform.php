<?php

declare(strict_types=1);

namespace App\Modules\Saas\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Producto SaaS compartido (Moodle u otro) que atiende a varios clientes. */
class SaasPlatform extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const KINDS = ['moodle', 'wordpress', 'custom', 'other'];
    public const ALLOCATION = ['active_users', 'storage', 'fixed_percent'];

    protected $table = 'saas_platforms';
    protected $fillable = ['code', 'name', 'product_kind', 'cloud_project_id', 'server_id', 'cost_allocation_method', 'base_version', 'owner_user_id'];
    protected $attributes = ['version' => 1, 'status' => 'active', 'cost_allocation_method' => 'active_users'];
    protected function casts(): array { return ['version' => 'integer']; }
    public function instances(): HasMany { return $this->hasMany(SaasInstance::class); }
}
