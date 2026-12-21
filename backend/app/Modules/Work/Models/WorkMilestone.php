<?php

declare(strict_types=1);

namespace App\Modules\Work\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hito de un proyecto a medida: una fase de la propuesta (docs/00 §30). */
class WorkMilestone extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const ACTIVATIONS = ['always', 'on_trigger', 'optional'];

    public const STATUSES = ['pending', 'active', 'delivered', 'accepted', 'skipped'];

    protected $table = 'work_milestones';

    protected $guarded = ['*'];

    protected $attributes = ['version' => 1, 'status' => 'pending'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer', 'hours_budget' => 'decimal:2', 'amount_minor' => 'integer', 'version' => 'integer',
            'activated_at' => 'datetime', 'delivered_at' => 'datetime', 'accepted_at' => 'datetime', 'support_until' => 'date',
        ];
    }

    public function project(): BelongsTo { return $this->belongsTo(WorkProject::class, 'work_project_id'); }
}
