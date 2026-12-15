<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Macro de respuesta (respuesta enlatada) del Soporte. Tabla canónica `support_macros`. */
class SupportMacro extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes, TracksVersionAndActor;

    protected $table = 'support_macros';

    protected $fillable = ['title', 'body', 'category', 'is_active', 'sort_order'];

    protected $attributes = ['is_active' => true, 'sort_order' => 0, 'version' => 1];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'version' => 'integer'];
    }
}
