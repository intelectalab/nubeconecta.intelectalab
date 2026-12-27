<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Filtros del listado de tickets, compartidos por la bandeja y la exportación. */
final class TicketListFilters
{
    public const EXACT = ['status', 'priority', 'assignee_id', 'type', 'channel', 'department'];

    public const UUIDS = ['customer_id', 'brand_id', 'tenant_account_id'];

    public const KEYS = [...self::EXACT, ...self::UUIDS, 'sla', 'open', 'unassigned', 'q'];

    /** @param array<string, mixed> $filters */
    public static function apply(Builder $query, array $filters): Builder
    {
        foreach (self::EXACT as $field) {
            $value = $filters[$field] ?? null;
            if ($value !== null && $value !== '') {
                $query->where($field, $value);
            }
        }
        // Filtros por entidad (uuid): se validan para no reventar la consulta con un id malformado.
        // tenant_account_id filtra la bandeja del operador por proveedor (RN-TEN-017).
        foreach (self::UUIDS as $field) {
            $value = $filters[$field] ?? null;
            if (is_string($value) && Str::isUuid($value)) {
                $query->where($field, $value);
            }
        }
        if (($filters['sla'] ?? null) === 'breached') {
            $query->where('sla_breached', true);
        }
        if (filter_var($filters['open'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNotIn('status', ['resolved', 'closed']);
        }
        if (filter_var($filters['unassigned'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNull('assignee_id')->whereNotIn('status', ['resolved', 'closed']);
        }
        if (is_string($q = $filters['q'] ?? null) && trim($q) !== '') {
            $like = '%'.addcslashes(trim($q), '%_\\').'%';
            $query->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhere('subject', 'ilike', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('legal_name', 'ilike', $like)->orWhere('trade_name', 'ilike', $like)));
        }

        return $query;
    }
}
