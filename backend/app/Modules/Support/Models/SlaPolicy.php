<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Política de SLA (general, por producto o por contrato) con sus tiempos por prioridad (sla_targets). */
final class SlaPolicy extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $table = 'sla_policies';

    protected $fillable = ['name', 'scope_type', 'scope_id', 'business_calendar', 'holiday_country', 'warn_at_percent', 'alert_recipients', 'is_active'];

    protected $attributes = ['scope_type' => 'global', 'business_calendar' => 'default', 'warn_at_percent' => 75, 'is_active' => true, 'alert_recipients' => '[]'];

    protected function casts(): array
    {
        return ['alert_recipients' => 'array', 'is_active' => 'boolean', 'warn_at_percent' => 'integer', 'version' => 'integer'];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(SlaTarget::class)->orderByRaw("array_position(array['critical','high','medium','low']::text[], priority)");
    }
}
