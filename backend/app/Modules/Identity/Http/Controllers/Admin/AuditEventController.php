<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Models\User;
use App\Modules\Customers\Models\AuditEntry;
use App\Modules\Identity\Http\Resources\AuditEventResource;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * «Actividad del sistema» (identity.audit_event.view): auditoría global de la
 * organización —quién hizo qué y cuándo— para gobernanza del superadmin.
 * Filtrable por actor (nombre), rol, acción (prefijo), tipo de actor y fecha.
 * Las acciones privilegiadas (del superadmin) solo las ve otro superadmin.
 */
final class AuditEventController
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditEntry::query()->with(['actor:id,name,type', 'actor.roles:id,code,name']);

        if (($action = trim((string) $request->input('filter.action'))) !== '') {
            $query->where('action', 'ilike', str_replace(['%', '_'], ['\%', '\_'], rtrim($action, '*')).'%');
        }
        if (($actorType = (string) $request->input('filter.actor_type')) !== '' && in_array($actorType, ['user', 'system', 'connector', 'api'], true)) {
            $query->where('actor_type', $actorType);
        }
        if (($entityType = trim((string) $request->input('filter.entity_type'))) !== '') {
            $query->where('entity_type', $entityType);
        }
        if (($actorq = trim((string) $request->input('filter.actor_q'))) !== '') {
            $query->whereHas('actor', fn (Builder $q) => $q->where('name', 'ilike', '%'.str_replace(['%', '_'], ['\%', '\_'], $actorq).'%'));
        }
        if (($role = trim((string) $request->input('filter.role'))) !== '') {
            $query->whereIn('actor_id', fn ($q) => $q->select('ur.user_id')->from('user_roles as ur')
                ->join('roles as r', 'r.id', '=', 'ur.role_id')->where('r.code', $role));
        }
        if (($from = trim((string) $request->input('filter.from'))) !== '') {
            $query->where('occurred_at', '>=', Carbon::parse($from)->startOfDay());
        }
        if (($to = trim((string) $request->input('filter.to'))) !== '') {
            $query->where('occurred_at', '<', Carbon::parse($to)->addDay()->startOfDay());
        }

        // Las acciones privilegiadas (superadmin) solo las ve otro superadmin.
        $viewer = $request->user();
        if (! $viewer instanceof User || ! in_array('superadmin', $viewer->activeRoleCodes(), true)) {
            $query->whereRaw("coalesce(metadata->>'actor_privileged','false') <> 'true'");
        }

        return CursorPagination::respond($query, $request, ['occurred_at', 'chain_seq'], AuditEventResource::class, '-occurred_at');
    }
}
