<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Proyecto de trabajo (`work_projects`); los de propuestas a medida llevan `quote_id`. */
class WorkProject extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'work_projects';

    protected $guarded = ['*'];

    protected $attributes = ['version' => 1, 'status' => 'active'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'due_on' => 'date', 'golive_support_until' => 'date', 'hours_budget' => 'decimal:2', 'version' => 'integer'];
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(WorkMilestone::class, 'work_project_id')->orderBy('sort_order')->orderBy('id');
    }
}
