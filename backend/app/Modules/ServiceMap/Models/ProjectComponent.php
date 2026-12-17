<?php

declare(strict_types=1);

namespace App\Modules\ServiceMap\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tabla canónica `project_components` (M-MAP). Fase 1: solo lectura. */
class ProjectComponent extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes, TracksVersionAndActor;

    protected $table = 'project_components';

    protected $guarded = [];
}
