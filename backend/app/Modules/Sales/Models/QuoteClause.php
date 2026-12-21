<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Condición COPIADA a una versión de propuesta (RN-SAL-015): no lee la biblioteca en vivo. */
class QuoteClause extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'quote_clauses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'version' => 'integer'];
    }

    public function quoteVersion(): BelongsTo { return $this->belongsTo(QuoteVersion::class, 'quote_version_id'); }
}
