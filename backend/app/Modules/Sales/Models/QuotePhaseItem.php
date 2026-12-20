<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Componente de alcance de una fase de proyecto. */
class QuotePhaseItem extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'quote_phase_items';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['hours' => 'decimal:2', 'sort_order' => 'integer', 'version' => 'integer'];
    }

    public function phase(): BelongsTo { return $this->belongsTo(QuotePhase::class, 'quote_phase_id'); }
}
