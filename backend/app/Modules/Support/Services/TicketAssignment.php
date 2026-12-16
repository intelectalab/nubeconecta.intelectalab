<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Models\Ticket;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Enrutado y asignación automática de tickets (RN-HLP-013/014, historia 88).
 *
 * - resolveDepartment: un ticket sin departamento recibe el de su tipo según
 *   `helpdesk.assignment.department_by_type` (resuelto por marca); se ignora un
 *   valor que no exista en `helpdesk.departments`.
 * - autoAssign: con `helpdesk.assignment.mode` distinto de `manual`, un ticket sin
 *   responsable se asigna a un usuario staff activo cuyo `users.helpdesk_departments`
 *   incluye el departamento del ticket. `least_loaded`: menos tickets abiertos y, en
 *   empate, quien lleva más tiempo sin recibir uno; `round_robin`: quien lleva más
 *   tiempo sin recibir uno (turno). Sin candidatos queda sin asignar y se avisa a
 *   `helpdesk.sla.alert_recipients`. Nunca reasigna un ticket con responsable; la
 *   asignación queda en auditoría con actor sistema y avisa al responsable (RN-HLP-010).
 */
final class TicketAssignment
{
    public function __construct(
        private readonly SettingsResolver $settings,
        private readonly UserNotifier $userNotifier,
        private readonly AuditLogger $audit,
    ) {}

    public function resolveDepartment(string $type, ?string $brandId): ?string
    {
        $context = $brandId !== null ? ['brand' => $brandId] : [];
        $map = $this->settings->get('helpdesk.assignment.department_by_type', $context);
        $dept = is_array($map) ? ($map[$type] ?? null) : null;
        if (! is_string($dept) || $dept === '') {
            return null;
        }

        return in_array($dept, $this->departments($context), true) ? $dept : null;
    }

    public function autoAssign(Ticket $ticket): void
    {
        if ($ticket->assignee_id !== null) {
            return; // nunca reasigna
        }
        $context = $ticket->brand_id !== null ? ['brand' => $ticket->brand_id] : [];
        $mode = (string) $this->settings->get('helpdesk.assignment.mode', $context);
        if ($mode === 'manual' || $mode === '') {
            return;
        }
        $dept = $ticket->department;
        if (! is_string($dept) || $dept === '') {
            return;
        }

        $candidates = $this->candidates($ticket->organization_id, $dept, $mode);
        if ($candidates === []) {
            $this->alertNoCandidate($ticket);

            return;
        }

        $userId = $candidates[0];
        $ticket->assignee_id = $userId;
        // Persistencia directa: la asignación del sistema no sube `version` (no es edición del usuario).
        DB::table('tickets')->where('id', $ticket->id)->update(['assignee_id' => $userId, 'updated_at' => now()]);

        $this->audit->record('ticket.assigned', 'ticket', $ticket->id, null, ['assignee_id' => $userId, 'mode' => $mode, 'auto' => true],
            actor: ['type' => 'system', 'id' => null], organizationId: $ticket->organization_id);
        $this->userNotifier->toUser($ticket->organization_id, $userId, 'ticket.assigned', 'Ticket asignado', $ticket->number.' · '.$ticket->subject, '#tickets/'.$ticket->number);
    }

    /** @return list<string> ids de candidatos, ya ordenados por el criterio del modo */
    private function candidates(string $org, string $dept, string $mode): array
    {
        $query = DB::table('users as u')
            ->where('u.organization_id', $org)->where('u.type', 'staff')->where('u.status', 'active')->whereNull('u.deleted_at')
            ->whereRaw('u.helpdesk_departments @> ?', [json_encode([$dept], JSON_THROW_ON_ERROR)])
            ->selectRaw("u.id, (select count(*) from tickets t where t.assignee_id = u.id and t.deleted_at is null and t.status not in ('resolved','closed')) as open_count, (select max(t2.created_at) from tickets t2 where t2.assignee_id = u.id) as last_assigned");

        // round_robin: turno (quien lleva más tiempo sin recibir). least_loaded: menos carga y, en empate, lo mismo.
        $query->orderByRaw($mode === 'round_robin'
            ? 'last_assigned asc nulls first, u.id asc'
            : 'open_count asc, last_assigned asc nulls first, u.id asc');

        return $query->pluck('u.id')->map(fn ($id): string => (string) $id)->all();
    }

    private function alertNoCandidate(Ticket $ticket): void
    {
        $recipients = $this->settings->get('helpdesk.sla.alert_recipients');
        $recipients = array_values(array_filter(is_array($recipients) ? $recipients : [], 'is_string'));
        foreach ($recipients as $userId) {
            $this->userNotifier->toUser($ticket->organization_id, $userId, 'ticket.unassigned', 'Ticket sin asignar',
                $ticket->number.' · '.$ticket->subject.' — sin personas en el departamento '.$ticket->department, '#tickets/'.$ticket->number);
        }
        $this->audit->record('ticket.assignment.no_candidates', 'ticket', $ticket->id, null, ['department' => $ticket->department],
            actor: ['type' => 'system', 'id' => null], organizationId: $ticket->organization_id);
    }

    /**
     * @param  array<string,string|null>  $context
     * @return list<string>
     */
    private function departments(array $context): array
    {
        $list = $this->settings->get('helpdesk.departments', $context);

        return array_values(array_filter(is_array($list) ? $list : [], 'is_string'));
    }
}
