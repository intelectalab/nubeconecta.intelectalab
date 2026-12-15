<?php

declare(strict_types=1);

namespace App\Shared\Database\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast de una columna PostgreSQL `text[]` (o `uuid[]`) a y desde un array PHP de
 * cadenas. PostgreSQL entrega el valor como literal `{a,b}`; al guardar se arma
 * el mismo literal. Solo cubre valores simples sin comillas ni comas internas,
 * que es lo que M-TEN guarda (códigos de plan, ids uuid).
 *
 * @implements CastsAttributes<list<string>, list<string>>
 */
final class PgTextArray implements CastsAttributes
{
    /** @return list<string> */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '{}' || $value === '') {
            return [];
        }
        if (is_array($value)) {
            return array_values($value);
        }

        $inner = trim((string) $value, '{}');
        if ($inner === '') {
            return [];
        }

        return array_map(static fn (string $v): string => trim($v, '"'), explode(',', $inner));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        $items = is_array($value) ? $value : [$value];
        $clean = array_map(static fn ($v): string => (string) $v, $items);

        return '{'.implode(',', $clean).'}';
    }
}
