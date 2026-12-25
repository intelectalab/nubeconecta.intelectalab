<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Http\Resources\TicketMessageResource;
use App\Modules\Support\Http\Resources\TicketResource;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Modules\Support\Services\SlaService;
use App\Modules\Support\Services\TicketAssignment;
use App\Modules\Support\Services\TicketCriticalAlert;
use App\Modules\Support\Services\TicketLinks;
use App\Modules\Customers\Contracts\CustomerRecipient;
use App\Modules\Work\Http\Resources\TaskResource;
use App\Modules\Work\Services\TaskService;
use App\Modules\Customers\Models\Contact;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Notifications\Services\UserNotifier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class TicketController
{
    private const STATUSES = ['new', 'open', 'in_progress', 'waiting_customer', 'waiting_provider', 'escalated', 'resolved', 'closed', 'reopened'];
    private const TYPES = ['incident', 'request', 'question', 'billing', 'complaint', 'security'];
    private const PRIORITIES = ['critical', 'high', 'medium', 'low'];
    private const CHANNELS = ['email', 'portal', 'whatsapp', 'phone', 'internal', 'monitoring', 'assistant', 'web_form'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Ticket::query()->whereNull('deleted_at')->with(['assignee:id,name', 'customer:id,trade_name,legal_name', 'tenantAccount:id,legal_name,saas_plan_id', 'tenantAccount.plan:id,name']);
        foreach (['status', 'priority', 'assignee_id', 'type', 'channel', 'department'] as $field) {
            if ($request->query($field) !== null && $request->query($field) !== '') $query->where($field, $request->query($field));
        }
        // Filtros por entidad (uuid): se validan para no reventar la consulta con un id malformado.
        // tenant_account_id filtra la bandeja del operador por proveedor (RN-TEN-017).
        foreach (['customer_id', 'brand_id', 'tenant_account_id'] as $field) {
            $value = $request->query($field);
            if (is_string($value) && Str::isUuid($value)) $query->where($field, $value);
        }
        if ($request->query('sla') === 'breached') $query->where('sla_breached', true);
        if (filter_var($request->query('open'), FILTER_VALIDATE_BOOLEAN)) $query->whereNotIn('status', ['resolved', 'closed']);
        if (filter_var($request->query('unassigned'), FILTER_VALIDATE_BOOLEAN)) $query->whereNull('assignee_id')->whereNotIn('status', ['resolved', 'closed']);
        if (is_string($q = $request->query('q')) && trim($q) !== '') {
            $like = '%'.addcslashes(trim($q), '%_\\').'%';
            $query->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhere('subject', 'ilike', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('legal_name', 'ilike', $like)->orWhere('trade_name', 'ilike', $like)));
        }
        // Bandeja (P-HLP-01): por defecto primero lo más grave y, a igual prioridad, lo que vence antes.
        // Se ordena por columnas calculadas en una subconsulta para que el cursor sepa paginar por ellas.
        $query->fromSub(DB::table('tickets')->selectRaw("tickets.*, case priority when 'critical' then 1 when 'high' then 2 when 'medium' then 3 else 4 end as priority_rank, coalesce(resolution_due_at, 'infinity'::timestamptz)::text as due_rank"), 'tickets');

        return CursorPagination::respond($query, $request, ['number', 'created_at', 'updated_at', 'priority_rank', 'due_rank'], TicketResource::class, 'priority_rank,due_rank,-created_at');
    }

    /** Conteos para la franja de resumen del listado (org-scopeado por el modelo). */
    public function summary(): JsonResponse
    {
        // OJO: el alias NO debe coincidir con una columna con cast del modelo. `sla_breached`
        // es boolean en Ticket; si el agregado se aliara igual, Eloquent castearía el conteo
        // (p. ej. 2 → true → (int) 1). Por eso se usa el alias `breached`.
        $row = Ticket::query()->whereNull('deleted_at')->selectRaw(
            'count(*) as total,'
            ." count(*) filter (where status not in ('resolved','closed')) as open_count,"
            .' count(*) filter (where sla_breached) as breached,'
            ." count(*) filter (where assignee_id is null and status not in ('resolved','closed')) as unassigned,"
            ." count(*) filter (where status = 'escalated') as escalated,"
            ." count(*) filter (where status = 'waiting_customer') as waiting_customer,"
            ." count(*) filter (where status = 'resolved') as resolved,"
            .' count(*) filter (where assignee_id = ? and status not in (\'resolved\',\'closed\')) as mine',
            [auth()->id()],
        )->first();

        return response()->json(['data' => [
            'total' => (int) $row->total,
            'open' => (int) $row->open_count,
            'sla_breached' => (int) $row->breached,
            'unassigned' => (int) $row->unassigned,
            'escalated' => (int) $row->escalated,
            'waiting_customer' => (int) $row->waiting_customer,
            'resolved' => (int) $row->resolved,
            'mine' => (int) $row->mine,
        ]]);
    }

    public function show(string $id): TicketResource { return new TicketResource(Ticket::query()->whereNull('deleted_at')->with(['assignee:id,name', 'customer:id,trade_name,legal_name', 'messages.authorUser:id,name', 'messages.authorContact:id,name', 'attachments', 'contact:id,name,email', 'tenantAccount:id,legal_name,saas_plan_id', 'tenantAccount.plan:id,name'])->findOrFail($id)); }

    public function store(Request $request): JsonResponse
    {
        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate([
            'customer_id' => ['nullable', 'uuid', Rule::exists('customers', 'id')->where('organization_id', $org)], 'contact_id' => ['nullable', 'uuid', Rule::exists('contacts', 'id')->where('organization_id', $org)],
            'brand_id' => ['nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)], 'type' => ['sometimes', Rule::in(self::TYPES)],
            'priority' => ['sometimes', Rule::in(self::PRIORITIES)], 'channel' => ['required', Rule::in(self::CHANNELS)], 'subject' => ['required', 'string', 'max:500'],
            'assignee_id' => ['nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $org)], 'department' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'string', 'max:120'], 'level' => ['sometimes', 'integer', 'between:1,3'],
            'custom' => ['sometimes', 'array'], 'resolution_due_at' => ['nullable', 'date'],
            // P-HLP-02: descripción (primer mensaje) y servicio afectado del mismo cliente.
            'description' => ['nullable', 'string', 'max:20000'], 'service_id' => ['nullable', 'uuid'],
        ]);
        $description = trim((string) ($data['description'] ?? ''));
        $serviceId = $data['service_id'] ?? null;
        unset($data['description'], $data['service_id']);
        $this->assertContactOfCustomer($data['contact_id'] ?? null, $data['customer_id'] ?? null);
        try {
            $ticket = DB::transaction(function () use ($data, $org, $description, $serviceId): Ticket {
                DB::table('code_sequences')->insertOrIgnore(['organization_id' => $org, 'entity' => 'ticket', 'prefix' => 'TIC', 'padding' => 6, 'next_value' => 1]);
                // Enruta al departamento por tipo antes de crear (RN-HLP-013): así no hay un segundo save que suba la versión.
                if (empty($data['department'])) {
                    $dept = app(TicketAssignment::class)->resolveDepartment((string) ($data['type'] ?? 'request'), $data['brand_id'] ?? null);
                    if ($dept !== null) { $data['department'] = $dept; }
                }
                $ticket = Ticket::query()->create($data + ['number' => DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'ticket'])->code]);
                app(SlaService::class)->applyOnCreate($ticket);
                if ($description !== '') $this->storeDescription($ticket, $description);
                if ($serviceId !== null) app(TicketLinks::class)->link($ticket, 'service', $serviceId);
                if ($ticket->priority === 'critical') app(TicketCriticalAlert::class)->markTransition($ticket);
                $this->audit->record('ticket.created', 'ticket', $ticket->id, null, $ticket->refresh()->attributesToArray());
                return $ticket;
            });
        } catch (QueryException $exception) { $this->translateDatabaseException($exception); throw $exception; }
        $this->notifyAssigned($ticket, null);
        if ($ticket->assignee_id === null) app(TicketAssignment::class)->autoAssign($ticket);
        if ($ticket->priority === 'critical') app(TicketCriticalAlert::class)->alert($ticket);
        return (new TicketResource($ticket))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): TicketResource
    {
        $ticket = Ticket::query()->whereNull('deleted_at')->findOrFail($id);
        $org = app(CurrentOrganization::class)->id();
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'type' => ['sometimes', Rule::in(self::TYPES)], 'status' => ['sometimes', Rule::in(self::STATUSES)], 'priority' => ['sometimes', Rule::in(self::PRIORITIES)], 'subject' => ['sometimes', 'string', 'max:500'], 'assignee_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('users', 'id')->where('organization_id', $org)], 'customer_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('customers', 'id')->where('organization_id', $org)], 'contact_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('contacts', 'id')->where('organization_id', $org)], 'brand_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)], 'department' => ['sometimes', 'nullable', 'string', 'max:120'], 'category' => ['sometimes', 'nullable', 'string', 'max:120'], 'level' => ['sometimes', 'integer', 'between:1,3'], 'custom' => ['sometimes', 'array'], 'resolution_due_at' => ['sometimes', 'nullable', 'date']]);
        if (array_key_exists('contact_id', $data)) $this->assertContactOfCustomer($data['contact_id'], $data['customer_id'] ?? $ticket->customer_id);
        try {
            $previousAssignee = $ticket->assignee_id;
            $departmentBefore = $ticket->department;
            $becameCritical = isset($data['priority']) && $data['priority'] === 'critical' && $ticket->priority !== 'critical';
            DB::transaction(function () use ($ticket, $data, $becameCritical): void {
                VersionGuard::check($ticket, $data['version']);
                $before = $ticket->attributesToArray();
                if (isset($data['status']) && $data['status'] !== $ticket->status) {
                    $allowed = ['new' => ['open', 'in_progress'], 'open' => ['in_progress', 'waiting_customer', 'waiting_provider', 'escalated', 'resolved'], 'in_progress' => ['waiting_customer', 'waiting_provider', 'escalated', 'resolved'], 'waiting_customer' => ['in_progress', 'resolved'], 'waiting_provider' => ['in_progress', 'resolved'], 'escalated' => ['in_progress', 'resolved'], 'resolved' => ['closed', 'reopened'], 'closed' => ['reopened'], 'reopened' => ['open', 'in_progress']];
                    if (! in_array($data['status'], $allowed[$ticket->status] ?? [], true)) throw ProblemException::validation(['status' => ['Transición de estado no permitida.']]);
                    if ($data['status'] === 'resolved' || $data['status'] === 'closed') $ticket->resolved_at ??= now();
                    if ($data['status'] === 'closed') $ticket->closed_at = now();
                    if ($data['status'] === 'reopened') { $ticket->reopened_count++; $ticket->closed_at = null; }
                    app(SlaService::class)->onStatusChange($ticket, $ticket->status, $data['status']);
                }
                $ticket->fill(array_diff_key($data, ['version' => true]));
                $ticket->save();
                if ($becameCritical) app(TicketCriticalAlert::class)->markTransition($ticket);
                $this->audit->record('ticket.updated', 'ticket', $ticket->id, $before, $ticket->refresh()->attributesToArray());
            });
        } catch (QueryException $exception) { $this->translateDatabaseException($exception); throw $exception; }
        $this->notifyAssigned($ticket, $previousAssignee);
        // Cambió el departamento de un ticket sin responsable → reintenta la asignación automática (RN-HLP-014).
        if ($ticket->assignee_id === null && $ticket->department !== $departmentBefore && ! empty($ticket->department)) {
            app(TicketAssignment::class)->autoAssign($ticket);
        }
        if ($becameCritical) app(TicketCriticalAlert::class)->alert($ticket);
        return new TicketResource($ticket);
    }

    /** Aviso secundario al nuevo responsable (no bloquea la acción; omite autoasignación). */
    private function notifyAssigned(Ticket $ticket, ?string $previous): void
    {
        $to = $ticket->assignee_id;
        if ($to === null || $to === $previous || $to === (string) auth()->id()) {
            return;
        }
        app(UserNotifier::class)->toUser($ticket->organization_id, $to, 'ticket.assigned', 'Ticket asignado', $ticket->number.' · '.$ticket->subject, '#tickets/'.$ticket->number);
    }

    /** Aviso in-app al usuario del portal del cliente (contacto del ticket o, si no, el principal) cuando el agente responde. */
    private function notifyCustomerReplied(Ticket $ticket): void
    {
        try {
            $contact = $ticket->contact_id ? Contact::query()->where('customer_id', $ticket->customer_id)->whereNotNull('user_id')->find($ticket->contact_id) : null;
            $contact ??= Contact::query()->where('customer_id', $ticket->customer_id)->where('is_primary', true)->whereNotNull('user_id')->first();
            if ($contact === null) {
                return;
            }
            app(UserNotifier::class)->toUser($ticket->organization_id, (string) $contact->user_id, 'ticket.replied', 'Respondimos a tu ticket', $ticket->number.' · '.$ticket->subject, '#soporte');
        } catch (\Throwable) {
            // Aviso secundario: nunca debe afectar la respuesta ya guardada.
        }
    }

    public function destroy(string $id): Response
    {
        $ticket = Ticket::query()->whereNull('deleted_at')->findOrFail($id);
        $before = $ticket->attributesToArray();
        $ticket->delete();
        $this->audit->record('ticket.deleted', 'ticket', $ticket->id, $before, null);
        return response()->noContent();
    }

    public function addMessage(Request $request, string $id): JsonResponse
    {
        $ticket = Ticket::query()->whereNull('deleted_at')->findOrFail($id);
        $data = $request->validate(['author_type' => ['sometimes', Rule::in(['staff'])], 'channel' => ['required', Rule::in(['email', 'portal', 'whatsapp', 'phone', 'internal'])], 'body' => ['required', 'string', 'min:1'], 'is_internal' => ['sometimes', 'boolean'], 'in_reply_to' => ['nullable', 'string', 'max:500']]);
        if (($data['is_internal'] ?? false) && $data['channel'] !== 'internal') throw ProblemException::validation(['channel' => ['Las notas internas requieren el canal internal.']]);
        $message = DB::transaction(function () use ($ticket, $data): TicketMessage {
            $message = TicketMessage::query()->create($data + ['ticket_id' => $ticket->id, 'author_type' => 'staff', 'author_user_id' => auth()->id()]);
            // Una nota interna no es respuesta al cliente: no detiene el SLA de primera respuesta (createTicketInternalNote).
            if (! $message->is_internal) $ticket->first_responded_at ??= now();
            $ticket->version = (int) $ticket->version + 1; // actividad del ticket: sube la versión, así otro agente con la ficha abierta recibe 409
            $ticket->save();
            $this->audit->record('ticket.message.created', 'ticket', $ticket->id, null, ['message_id' => $message->id]);
            return $message;
        });
        $email = ['status' => 'not_applicable', 'to' => null];
        if (! $message->is_internal && in_array($message->channel, ['email', 'portal'], true)) {
            $email = $this->emailCustomerReply($ticket, $message);
            $this->notifyCustomerReplied($ticket);
        }
        $message->setRelation('authorUser', auth()->user());
        return (new TicketMessageResource($message))->additional(['meta' => ['email' => $email]])->response()->setStatusCode(201);
    }

    /**
     * Correo al cliente con la respuesta. Nunca tumba el mensaje ya guardado, pero dice qué pasó para que
     * el panel no anuncie "enviada" cuando no salió.
     *
     * @return array{status: 'queued'|'no_recipient'|'failed', to: ?string}
     */
    private function emailCustomerReply(Ticket $ticket, TicketMessage $message): array
    {
        try {
            $to = app(CustomerRecipient::class)->resolve($ticket->customer_id, $ticket->contact_id);
            if ($to === null) {
                Log::warning('notify destinatario sin email', ['event' => 'ticket.customer_reply', 'ticket_id' => $ticket->id]);

                return ['status' => 'no_recipient', 'to' => null];
            }
            app(NotificationService::class)->send([
                'event' => 'ticket.customer_reply', 'template_code' => 'ticket.customer_reply', 'recipient_address' => $to['email'],
                'customer_id' => $ticket->customer_id, 'recipient_contact_id' => $to['contact_id'], 'brand_id' => $ticket->brand_id,
                'entity_type' => 'ticket', 'entity_id' => $ticket->id, 'dedupe_key' => 'ticket_message:'.$message->id,
                'variables' => ['numero' => $ticket->number, 'cliente' => $to['name'], 'mensaje' => $message->body, 'asunto' => $ticket->subject],
            ]);

            return ['status' => 'queued', 'to' => $to['email']];
        } catch (\Throwable $e) {
            try { Log::warning('notify falló', ['event' => 'ticket.customer_reply', 'error' => $e->getMessage()]); } catch (\Throwable) { /* logging no disponible */ }

            return ['status' => 'failed', 'to' => null];
        }
    }

    /**
     * Primer mensaje del alta rápida. Con cliente es lo que pidió el cliente (transcrito por el agente);
     * sin cliente es una nota interna. En ningún caso cuenta como primera respuesta.
     */
    private function storeDescription(Ticket $ticket, string $body): void
    {
        $fromCustomer = $ticket->customer_id !== null && $ticket->channel !== 'internal' && $ticket->channel !== 'monitoring';
        $message = TicketMessage::query()->create([
            'ticket_id' => $ticket->id, 'body' => $body, 'is_internal' => ! $fromCustomer,
            'author_type' => $fromCustomer ? 'customer' : 'staff', 'author_contact_id' => $fromCustomer ? $ticket->contact_id : null, 'author_user_id' => $fromCustomer ? null : auth()->id(),
            'channel' => $fromCustomer && in_array($ticket->channel, ['email', 'portal', 'whatsapp', 'phone'], true) ? $ticket->channel : ($fromCustomer ? 'portal' : 'internal'),
        ]);
        $this->audit->record('ticket.message.created', 'ticket', $ticket->id, null, ['message_id' => $message->id, 'registered_by' => auth()->id()]);
    }

    private function assertContactOfCustomer(?string $contactId, ?string $customerId): void
    {
        if ($contactId !== null && ! Contact::query()->whereKey($contactId)->where('customer_id', $customerId)->exists()) {
            throw ProblemException::validation(['contact_id' => ['El contacto no pertenece al cliente del ticket.']]);
        }
    }

    public function links(string $id): JsonResponse
    {
        return response()->json(['data' => app(TicketLinks::class)->describe($this->find($id))]);
    }

    public function addLink(Request $request, string $id): JsonResponse
    {
        $ticket = $this->find($id);
        $data = $request->validate(['linkable_type' => ['required', Rule::in(TicketLinks::LINKABLE)], 'linkable_id' => ['required', 'uuid']]);
        $link = app(TicketLinks::class)->link($ticket, $data['linkable_type'], $data['linkable_id']);

        return response()->json(['data' => $link->only(['id', 'ticket_id', 'linkable_type', 'linkable_id', 'version', 'created_at'])], 201);
    }

    public function removeLink(string $id, string $linkId): Response
    {
        app(TicketLinks::class)->unlink($this->find($id), $linkId);

        return response()->noContent();
    }

    /** Tarea vinculada al ticket; sin datos hereda asunto, prioridad, cliente, servicio y responsable. */
    public function createTask(Request $request, string $id): JsonResponse
    {
        $rules = app(TaskService::class)->rules();
        $rules['title'] = ['sometimes', 'string', 'max:500'];
        $task = app(TicketLinks::class)->createTask($this->find($id), $request->validate($rules));

        return (new TaskResource($task))->response()->setStatusCode(201);
    }

    private function find(string $id): Ticket { return Ticket::query()->whereNull('deleted_at')->findOrFail($id); }

    private function translateDatabaseException(QueryException $exception): void
    {
        $state = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($state === '23503') throw ProblemException::validation(['reference' => ['La referencia indicada no existe.']]);
        if ($state === '23505') throw ProblemException::validation(['number' => ['El correlativo ya está en uso.']]);
    }
}
