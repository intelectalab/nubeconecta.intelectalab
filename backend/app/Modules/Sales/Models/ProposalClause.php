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
            get: fn (?string $value): array => self::parsePgTextArray($value),
            set: fn (mixed $value): string => '{'.implode(',', array_map(
                fn ($t): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $t).'"',
                array_values((array) $value),
            )).'}',
        );
    }

    /**
     * Parser del literal text[] de PostgreSQL (p.ej. `{pago,"a \"b\""}`) a una lista de cadenas.
     * No usa str_getcsv, cuyo manejo del escape es defectuoso con comillas internas.
     *
     * @return list<string>
     */
    private static function parsePgTextArray(?string $value): array
    {
        if ($value === null || $value === '' || $value === '{}') {
            return [];
        }
        $inner = substr($value, 1, -1);
        $len = strlen($inner);
        $result = [];
        $i = 0;
        while ($i < $len) {
            if ($inner[$i] === '"') {
                $i++;
                $buf = '';
                while ($i < $len && $inner[$i] !== '"') {
                    if ($inner[$i] === '\\' && $i + 1 < $len) {
                        $i++;
                    }
                    $buf .= $inner[$i];
                    $i++;
                }
                $i++; // comilla de cierre
                $result[] = $buf;
            } else {
                $buf = '';
                while ($i < $len && $inner[$i] !== ',') {
                    $buf .= $inner[$i];
                    $i++;
                }
                $result[] = $buf;
            }
            if ($i < $len && $inner[$i] === ',') {
                $i++;
            }
        }

        return $result;
    }
}
