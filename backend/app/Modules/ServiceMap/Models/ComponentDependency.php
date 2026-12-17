<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;


/** Tabla canónica `component_dependencies` (M-MAP). Fase 1: solo lectura. */
class ComponentDependency extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'component_dependencies';

    protected $guarded = [];
}
