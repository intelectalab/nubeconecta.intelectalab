<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketLink;
use App\Modules\Work\Models\Task;
use App\Modules\Work\Services\TaskService;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Vínculos del ticket (RN-HLP-010: solo con servicios y dominios del mismo cliente) y tarea creada desde él. */
final class TicketLinks
{
    /** Tipos que hoy se pueden vincular a mano; el resto del contrato (`server`, `incident`…) no tiene pantalla. */
    public const LINKABLE = ['service', 'domain'];

    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly AuditLogger $audit,
        private readonly TaskService $tasks,
    ) {}

    public function link(Ticket $ticket, string $type, string $id): TicketLink
    {
        $entity = DB::table($type === 'service' ? 'services' : 'domains')->where('organization_id', $this->organization->id())->where('id', $id)->first(['id', 'customer_id']);
        if ($entity === null || $ticket->customer_id === null || (string) $entity->customer_id !== (string) $ticket->customer_id) {
            throw ProblemException::validation(['linkable_id' => ['Solo se vincula un servicio o dominio del mismo cliente del ticket.']]);
        }

        return $this->attach($ticket, $type, $id);
    }

    public function unlink(Ticket $ticket, string $linkId): void
    {
        DB::transaction(function () use ($ticket, $linkId): void {
            $link = TicketLink::query()->where('ticket_id', $ticket->id)->whereIn('linkable_type', self::LINKABLE)->findOrFail($linkId);
            $before = $link->attributesToArray();
            $link->delete();
            $this->audit->record('ticket.unlinked', 'ticket', $ticket->id, $before, null, [], $ticket->customer_id);
        });
    }

    /** @param array<string, mixed> $data */
    public function createTask(Ticket $ticket, array $data): Task
    {
        return DB::transaction(function () use ($ticket, $data): Task {
            $service = TicketLink::query()->where('ticket_id', $ticket->id)->where('linkable_type', 'service')->orderBy('created_at')->value('linkable_id');
            $task = $this->tasks->create($data + [
                'title' => $ticket->number.' · '.$ticket->subject, 'priority' => $ticket->priority, 'customer_id' => $ticket->customer_id,
                'service_id' => $service, 'assignee_id' => $ticket->assignee_id,
            ]);
            $task->forceFill(['source_type' => 'ticket', 'source_id' => $ticket->id])->save();
            $this->attach($ticket, 'task', (string) $task->id);

            return $task->refresh();
        });
    }

    /** Vínculos con el texto y el estado que muestra el panel. @return list<array<string, mixed>> */
    public function describe(Ticket $ticket): array
    {
        $links = TicketLink::query()->where('ticket_id', $ticket->id)->whereIn('linkable_type', [...self::LINKABLE, 'task'])->orderBy('created_at')->get();
        $ids = static fn (string $type): Collection => $links->where('linkable_type', $type)->pluck('linkable_id');
        $rows = [
            'service' => DB::table('services')->whereIn('id', $ids('service'))->get(['id', 'code', 'label', 'status'])->keyBy('id')->map(fn ($s): array => ['label' => trim($s->code.' · '.$s->label, ' ·'), 'status' => $s->status]),
            'domain' => DB::table('domains')->whereIn('id', $ids('domain'))->get(['id', 'name', 'status'])->keyBy('id')->map(fn ($d): array => ['label' => $d->name, 'status' => $d->status]),
            'task' => DB::table('tasks')->whereIn('id', $ids('task'))->whereNull('deleted_at')->get(['id', 'number', 'title', 'status'])->keyBy('id')->map(fn ($t): array => ['label' => $t->number.' · '.$t->title, 'status' => $t->status]),
        ];

        return $links->map(fn (TicketLink $l): ?array => ($row = $rows[$l->linkable_type]->get($l->linkable_id)) === null ? null
            : ['id' => $l->id, 'linkable_type' => $l->linkable_type, 'linkable_id' => $l->linkable_id, 'created_at' => $l->created_at] + $row)->filter()->values()->all();
    }

    private function attach(Ticket $ticket, string $type, string $id): TicketLink
    {
        return DB::transaction(function () use ($ticket, $type, $id): TicketLink {
            $key = ['ticket_id' => $ticket->id, 'linkable_type' => $type, 'linkable_id' => $id];
            $existing = TicketLink::query()->where($key)->first();
            if ($existing !== null) {
                return $existing;
            }
            $link = TicketLink::query()->create($key);
            $this->audit->record('ticket.linked', 'ticket', $ticket->id, null, $link->attributesToArray(), [], $ticket->customer_id);

            return $link;
        });
    }
}
