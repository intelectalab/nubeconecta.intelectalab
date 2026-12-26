<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Automation\Contracts\ReportExporter;
use App\Modules\Support\Models\Ticket;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reporte `tickets`. Solo columnas de la bandeja: sin mensajes, notas internas, campos
 * personalizados ni adjuntos.
 */
final class TicketsReportExporter implements ReportExporter
{
    private const STATUSES = ['new' => 'Nuevo', 'open' => 'Abierto', 'in_progress' => 'En curso', 'waiting_customer' => 'Esperando al cliente', 'waiting_provider' => 'Esperando al proveedor', 'escalated' => 'Escalado', 'resolved' => 'Resuelto', 'closed' => 'Cerrado', 'reopened' => 'Reabierto'];

    private const PRIORITIES = ['critical' => 'Crítica', 'high' => 'Alta', 'medium' => 'Media', 'low' => 'Baja'];

    private const TYPES = ['incident' => 'Incidente', 'request' => 'Solicitud', 'question' => 'Consulta', 'billing' => 'Facturación', 'complaint' => 'Reclamo', 'security' => 'Seguridad'];

    public function __construct(private readonly CurrentOrganization $organization) {}

    public function report(): string
    {
        return 'tickets';
    }

    public function permission(): string
    {
        return 'helpdesk.ticket.export';
    }

    public function validateFilters(array $filters): array
    {
        $errors = [];
        foreach ($filters as $key => $value) {
            if (! in_array($key, TicketListFilters::KEYS, true)) {
                $errors["filters.{$key}"] = ['Filtro no admitido.'];
            } elseif ($value !== null && ! is_scalar($value)) {
                $errors["filters.{$key}"] = ['El filtro debe ser un solo valor.'];
            } elseif (in_array($key, ['assignee_id', ...TicketListFilters::UUIDS], true)
                && $value !== null && $value !== '' && ! Str::isUuid($value)) {
                // Un id malformado no puede terminar exportando todo sin filtrar.
                $errors["filters.{$key}"] = ['Identificador no válido.'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::validation($errors);
        }

        return array_filter($filters, static fn ($v) => $v !== null && $v !== '');
    }

    public function headers(): array
    {
        return ['Número', 'Asunto', 'Estado', 'Prioridad', 'Tipo', 'Departamento', 'Marca', 'Cliente', 'Asignado', 'Creado', 'Resuelto'];
    }

    public function rows(array $filters): iterable
    {
        $org = $this->organization->id();
        $timezone = (string) DB::table('organizations')->where('id', $org)->value('default_timezone');
        $brands = DB::table('brands')->where('organization_id', $org)->pluck('name', 'id')->all();

        $query = Ticket::query()->with(['assignee:id,name', 'customer:id,trade_name,legal_name']);
        $tickets = TicketListFilters::apply($query, $filters)->orderBy('created_at')->orderBy('id')->lazy(500);
        $date = static fn (?CarbonInterface $at): string => $at === null ? '' : $at->copy()->setTimezone($timezone)->format('d/m/Y H:i');

        foreach ($tickets as $ticket) {
            yield [
                (string) $ticket->number,
                (string) $ticket->subject,
                self::STATUSES[$ticket->status] ?? (string) $ticket->status,
                self::PRIORITIES[$ticket->priority] ?? (string) $ticket->priority,
                self::TYPES[$ticket->type] ?? (string) $ticket->type,
                (string) $ticket->department,
                (string) ($brands[$ticket->brand_id] ?? ''),
                (string) ($ticket->customer?->trade_name ?: $ticket->customer?->legal_name),
                (string) $ticket->assignee?->name,
                $date($ticket->created_at),
                $date($ticket->resolved_at),
            ];
        }
    }
}
