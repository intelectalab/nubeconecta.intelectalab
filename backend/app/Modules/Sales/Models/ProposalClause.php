<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Condición reutilizable de la biblioteca de propuestas (§30, RN-SAL-015). */
class ProposalClause extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const KINDS = ['includes', 'excludes', 'assumption', 'clarification', 'condition'];

    protected $table = 'proposal_clauses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'version' => 'integer'];
    }

    /** `tags` es text[] de PostgreSQL: se lee y escribe como lista. */
    protected function tags(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => $value === null || $value === '{}' ? [] : array_map(
                fn (string $t): string => stripcslashes(trim($t, '"')),
                str_getcsv(trim($value, '{}'), ',', '"', '\\'),
            ),
            set: fn (mixed $value): string => '{'.implode(',', array_map(
                fn ($t): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $t).'"',
                array_values((array) $value),
            )).'}',
        );
    }
}
