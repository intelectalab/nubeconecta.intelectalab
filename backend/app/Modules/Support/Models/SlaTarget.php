<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tiempos de primera respuesta y solución (en minutos hábiles) por prioridad, dentro de una política de SLA. */
final class SlaTarget extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $table = 'sla_targets';

    protected $fillable = ['sla_policy_id', 'priority', 'first_response_minutes', 'resolution_minutes'];

    protected function casts(): array
    {
        return ['first_response_minutes' => 'integer', 'resolution_minutes' => 'integer', 'version' => 'integer'];
    }
}
