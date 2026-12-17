<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Settings\Services\BusinessCalendar;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Models\SlaPolicy;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Modules\Support\Services\SlaService;
use App\Modules\Support\Services\TicketAssignment;
use App\Modules\Support\Services\TicketAutoReply;
use App\Modules\Support\Services\TicketCriticalAlert;
use App\Modules\Tenancy\Models\TenantAccount;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Soporte de NubeConecta al proveedor (RN-TEN-017 a RN-TEN-021, historia 517).
 * Reutiliza el módulo Support (tickets, mensajes, SLA, asignación, avisos): el
 * ticket vive en la organización operadora a nombre de la cuenta del inquilino
 * (`operator_customer_id`), con `tickets.tenant_account_id`. No crea una mesa de
 * ayuda paralela. El personal del inquilino solo ve sus tickets y nunca las notas
 * internas del operador.
 */
final class TenantSupportTicketService
{
    /** Tipos que el proveedor puede abrir (RN-TEN-019): complaint/security quedan fuera. */
    public const ALLOWED_TYPES = ['incident', 'request', 'question', 'billing'];

    /** Estados de cuenta que bloquean ABRIR un ticket (RN-TEN-021). */
    private const CREATE_BLOCKED_STATES = ['cancelled', 'closed'];

    /** Estados de ticket cerrados: no admiten respuesta del proveedor. */
    private const CLOSED_TICKET_STATES = ['resolved', 'closed'];

    public function __construct(
        private readonly CurrentOrganization $org,
        private readonly SlaService $sla,
        private readonly BusinessCalendar $calendar,
        private readonly TicketAssignment $assignment,
        private readonly TicketCriticalAlert $criticalAlert,
        private readonly TicketAutoReply $autoReply,
        private readonly SettingsResolver $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Resuelve la cuenta del inquilino del usuario de la sesión por su organización.
     * Un usuario de la organización operadora (sin cuenta) recibe 404 (RN-TEN-018).
     */
    public function resolveAccountOrFail(): TenantAccount
    {
        $account = TenantAccount::query()
            ->withoutGlobalScope('organization')
            ->where('tenant_organization_id', $this->org->id())
            ->first();

        if ($account === null) {
            throw ProblemException::notFound();
        }

        return $account;
    }

    /**
     * Consulta base de los tickets de la cuenta, en la organización operadora. Sin el
     * scope global (la consulta la ejecuta la paginación fuera del contexto operador):
     * se fija organization_id y tenant_account_id a mano, sin fuga entre organizaciones.
     */
    public function query(TenantAccount $account)
    {
        return Ticket::query()
            ->withoutGlobalScope('organization')
            ->where('organization_id', $account->organization_id)
            ->whereNull('deleted_at')
            ->where('tenant_account_id', $account->id);
    }

    /** Detalle de un ticket de la cuenta; uno ajeno responde 404 (RN-TEN-018). */
    public function find(TenantAccount $account, string $id): Ticket
    {
        return $this->inOperatorOrg($account, function () use ($account, $id): Ticket {
            $ticket = Ticket::query()
                ->whereNull('deleted_at')
                ->where('tenant_account_id', $account->id)
                ->find($id);

            if ($ticket === null) {
                throw ProblemException::notFound();
            }

            return $ticket->load(['messages' => fn ($q) => $q->where('is_internal', false)->orderBy('created_at')]);
        });
    }

    /**
     * Abre un ticket a NubeConecta a nombre del cliente operador de la cuenta.
     *
     * @param  array{type?:string,priority?:string,subject:string,body?:string}  $data
     */
    public function open(TenantAccount $account, array $data, User $actor): Ticket
    {
        if (in_array($account->status, self::CREATE_BLOCKED_STATES, true)) {
            throw new ProblemException(423, 'account_locked', 'La cuenta está '.$account->status.': no puede abrir tickets nuevos (RN-TEN-021).');
        }
        if ($account->operator_customer_id === null) {
            // RN-TEN-017: un ticket con tenant_account_id exige cliente. Sin cliente operador no se puede abrir.
            throw new ProblemException(409, 'tenant_customer_missing', 'La cuenta aún no tiene cliente de facturación; no se puede abrir el ticket.');
        }

        return $this->inOperatorOrg($account, function () use ($account, $data, $actor): Ticket {
            $operatorOrg = (string) $account->organization_id;

            $ticket = DB::transaction(function () use ($account, $data, $actor, $operatorOrg): Ticket {
                DB::table('code_sequences')->insertOrIgnore(['organization_id' => $operatorOrg, 'entity' => 'ticket', 'prefix' => 'TIC', 'padding' => 6, 'next_value' => 1]);
                $ticket = (new Ticket)->fill([
                    'number' => DB::selectOne('select hub_next_code(?, ?) as code', [$operatorOrg, 'ticket'])->code,
                    'customer_id' => $account->operator_customer_id,
                    'tenant_account_id' => $account->id,
                    'channel' => 'portal',
                    'status' => 'new',
                    'priority' => $data['priority'] ?? 'medium',
                    'type' => $data['type'] ?? 'request',
                    'subject' => $data['subject'],
                ]);
                // Departamento por tipo (RN-TEN-019 → RN-HLP-013) antes del primer save.
                $dept = $this->assignment->resolveDepartment((string) $ticket->type, $ticket->brand_id);
                if ($dept !== null) {
                    $ticket->department = $dept;
                }
                $ticket->save();

                // SLA fijo al crear (RN-TEN-020): prioritario por plan o el del operador.
                $this->applySla($ticket, $account);

                if ($ticket->priority === 'critical') {
                    $this->criticalAlert->markTransition($ticket);
                }

                if (isset($data['body']) && $data['body'] !== '') {
                    $ticket->messages()->create([
                        'author_type' => 'customer',
                        'author_user_id' => $actor->id,
                        'is_internal' => false,
                        'channel' => 'portal',
                        'body' => $data['body'],
                    ]);
                }

                return $ticket;
            });

            $this->audit->record('tenant_support_ticket.opened', 'ticket', (string) $ticket->id, null,
                ['number' => $ticket->number, 'type' => $ticket->type, 'priority' => $ticket->priority],
                ['tenant_account_id' => $account->id], $account->operator_customer_id, ['type' => 'user', 'id' => $actor->id], $operatorOrg);

            // Respuesta automática de recepción al cliente (RN-HLP-011).
            $this->autoReply->sendFor($ticket);

            return $ticket->refresh()->load(['messages' => fn ($q) => $q->where('is_internal', false)->orderBy('created_at')]);
        });
    }

    /**
     * El proveedor responde un ticket abierto como mensaje del cliente (RN-TEN-019).
     * Permitido con la cuenta suspendida o cancelada mientras el ticket siga abierto
     * (RN-TEN-021).
     */
    public function reply(TenantAccount $account, string $id, string $body, User $actor): TicketMessage
    {
        return $this->inOperatorOrg($account, function () use ($account, $id, $body, $actor): TicketMessage {
            $ticket = Ticket::query()
                ->whereNull('deleted_at')
                ->where('tenant_account_id', $account->id)
                ->find($id);

            if ($ticket === null) {
                throw ProblemException::notFound();
            }
            if (in_array($ticket->status, self::CLOSED_TICKET_STATES, true)) {
                throw new ProblemException(409, 'ticket_closed', 'El ticket ya está cerrado; abre uno nuevo.');
            }

            $message = $ticket->messages()->create([
                'author_type' => 'customer',
                'author_user_id' => $actor->id,
                'is_internal' => false,
                'channel' => 'portal',
                'body' => $body,
            ]);

            $ticket->forceFill(['last_customer_activity_at' => CarbonImmutable::now()])->save();

            return $message;
        });
    }

    /**
     * Al cerrarse la cuenta, sus tickets abiertos pasan a cerrados con un mensaje de
     * sistema (RN-TEN-021). Se invoca desde el observador de TenantAccount.
     */
    public function closeOpenTicketsForClosedAccount(TenantAccount $account): void
    {
        $this->inOperatorOrg($account, function () use ($account): void {
            $open = Ticket::query()
                ->whereNull('deleted_at')
                ->where('tenant_account_id', $account->id)
                ->whereNotIn('status', self::CLOSED_TICKET_STATES)
                ->get();

            foreach ($open as $ticket) {
                DB::transaction(function () use ($ticket): void {
                    $now = CarbonImmutable::now();
                    $ticket->messages()->create([
                        'author_type' => 'system',
                        'is_internal' => false,
                        'channel' => 'portal',
                        'body' => 'La cuenta del proveedor se cerró; este ticket se cierra automáticamente.',
                    ]);
                    $ticket->forceFill(['status' => 'closed', 'resolved_at' => $ticket->resolved_at ?? $now, 'closed_at' => $now])->save();
                });
            }
        });
    }

    /**
     * Fija los vencimientos del SLA al crear (RN-TEN-020). Si el plan vigente tiene la
     * función `priority_support`, usa `tenancy.support.priority_sla_targets`; si no, el
     * SLA normal del operador (SlaService). Sin política/horario configurado, sin SLA.
     */
    private function applySla(Ticket $ticket, TenantAccount $account): void
    {
        if (! $this->planHasPriority($account)) {
            $this->sla->applyOnCreate($ticket);

            return;
        }

        $policy = SlaPolicy::query()->where('scope_type', 'global')->where('is_active', true)->first();
        if ($policy === null) {
            return;
        }
        $targets = (array) $this->settings->get('tenancy.support.priority_sla_targets');
        $target = $targets[$ticket->priority] ?? null;
        if (! is_array($target)) {
            return;
        }
        $start = CarbonImmutable::instance($ticket->created_at ?? CarbonImmutable::now());
        $firstResponse = $this->dueFromSpec($start, $target['first_response'] ?? null, $policy);
        $resolution = $this->dueFromSpec($start, $target['resolution'] ?? null, $policy);
        if ($firstResponse === null || $resolution === null) {
            return;
        }
        $ticket->forceFill([
            'sla_policy_id' => $policy->id,
            'first_response_due_at' => $firstResponse,
            'resolution_due_at' => $resolution,
        ])->save();
    }

    /** Convierte un objetivo {value, unit} en una fecha de vencimiento en tiempo hábil. */
    private function dueFromSpec(CarbonImmutable $start, mixed $spec, SlaPolicy $policy): ?CarbonImmutable
    {
        if (! is_array($spec)) {
            return null;
        }
        $value = (int) ($spec['value'] ?? 0);
        $unit = (string) ($spec['unit'] ?? 'business_hours');
        if ($value <= 0) {
            return null;
        }
        try {
            return $unit === 'business_days'
                ? $this->calendar->addBusinessDays($start, $value, $policy->holiday_country, $policy->business_calendar)
                : $this->calendar->addBusinessMinutes($start, $value * 60, $policy->holiday_country, $policy->business_calendar);
        } catch (RuntimeException) {
            return null;
        }
    }

    private function planHasPriority(TenantAccount $account): bool
    {
        $plan = $account->plan;

        return $plan !== null && in_array('priority_support', (array) $plan->features, true);
    }

    /**
     * Ejecuta el callback con la organización actual fijada en la operadora (dueña de
     * la cuenta) y la restaura al terminar. El personal del inquilino consulta desde su
     * propia organización, pero el ticket vive en la operadora.
     *
     * @template T
     * @param  callable():T  $callback
     * @return T
     */
    private function inOperatorOrg(TenantAccount $account, callable $callback): mixed
    {
        $previous = $this->org->idOrNull();
        $this->org->set((string) $account->organization_id);
        try {
            return $callback();
        } finally {
            $this->org->set($previous);
        }
    }
}
