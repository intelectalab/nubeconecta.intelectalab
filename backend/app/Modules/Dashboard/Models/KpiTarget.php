<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Meta de un indicador por marca (o todas) y periodo (tabla `kpi_targets`). */
class KpiTarget extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'kpi_targets';

    protected $guarded = ['*'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['target_value' => 'float', 'target_minor' => 'integer', 'version' => 'integer'];
    }
}
