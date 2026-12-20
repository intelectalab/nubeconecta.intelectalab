<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fase de una versión de propuesta de proyecto (quotes.kind = project). */
class QuotePhase extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const ACTIVATIONS = ['always', 'on_trigger', 'optional'];

    protected $table = 'quote_phases';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['code' => 'integer', 'min_weeks' => 'integer', 'max_weeks' => 'integer', 'hours' => 'decimal:2', 'amount_minor' => 'integer', 'sort_order' => 'integer', 'version' => 'integer'];
    }

    public function quoteVersion(): BelongsTo { return $this->belongsTo(QuoteVersion::class, 'quote_version_id'); }

    public function items(): HasMany
    {
        return $this->hasMany(QuotePhaseItem::class, 'quote_phase_id')->orderBy('sort_order')->orderBy('id');
    }
}
