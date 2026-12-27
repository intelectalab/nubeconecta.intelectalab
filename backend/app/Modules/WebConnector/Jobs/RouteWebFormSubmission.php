<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Jobs;

use App\Modules\Notifications\Mail\CompanyInboxMail;
use App\Modules\Notifications\Services\CompanyInboxNotifier;
use App\Modules\Sales\Services\LeadService;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Modules\Support\Services\SlaService;
use App\Modules\Support\Services\TicketAssignment;
use App\Modules\Support\Services\TicketAutoReply;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Deriva un envío de formulario (`web_form_submissions`, estado received) a su destino
 * (M-WCN §7.7, RN-WCN): prospecto en el CRM (SAL), ticket (HLP) o correo. En todos los casos
 * avisa a la bandeja de la empresa para que el staff se entere. Idempotente: un envío ya
 * `routed` o `spam` no se vuelve a derivar (no duplica). Si falla, queda `failed` con el
 * motivo y se reintenta con espera creciente; la bandeja del panel permite reintentar a mano.
 *
 * Reutiliza servicios de otros módulos directamente (igual que WpComplaintController usa
 * ComplaintRegistrar): no importa lógica, invoca sus servicios públicos.
 */
final class RouteWebFormSubmission implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $submissionId,
    ) {
        $this->onQueue('default');
    }

    /** @return list<int> espera creciente entre reintentos (segundos). */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(
        CurrentOrganization $organization,
        LeadService $leads,
        SlaService $sla,
        TicketAssignment $assignment,
        TicketAutoReply $autoReply,
        CompanyInboxNotifier $inbox,
        AuditLogger $audit,
    ): void {
        $organization->set($this->organizationId);

        $submission = DB::table('web_form_submissions')
            ->where('organization_id', $this->organizationId)->where('id', $this->submissionId)->first();
        // Idempotencia: solo se deriva lo que sigue `received` o quedó `failed` (reintento).
        if ($submission === null || ! in_array($submission->status, ['received', 'failed'], true)) {
            return;
        }

        $form = DB::table('web_forms')
            ->where('organization_id', $this->organizationId)->where('id', $submission->web_form_id)->first();
        if ($form === null) {
            $this->markFailed('El formulario del envío ya no existe.');

            return;
        }

        $payload = json_decode((string) $submission->payload, true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? '')) ?: null;
        $company = trim((string) ($payload['company'] ?? '')) ?: null;
        $message = trim((string) ($payload['message'] ?? ''));
        $formName = $this->pickLocale($form->name) ?: 'formulario web';

        try {
            DB::transaction(function () use (
                $leads, $sla, $assignment, $autoReply, $inbox, $audit,
                $form, $submission, $name, $email, $phone, $company, $message, $formName
            ): void {
                $leadId = null;
                $ticketId = null;
                $emailedAt = null;

                switch ($form->destination) {
                    case 'lead':
                        $leadId = $this->createLead($leads, $form, $submission, $name, $email, $phone, $company);
                        break;
                    case 'ticket':
                        $ticketId = $this->createTicket($sla, $assignment, $autoReply, $audit, $form, $name, $email, $phone, $company, $message, $formName);
                        break;
                    case 'email':
                        $this->sendEmail($form, $formName, $name, $email, $phone, $company, $message, (string) ($submission->page_url ?? ''));
                        $emailedAt = now();
                        break;
                }

                // Aviso a la bandeja de la empresa en todos los destinos: garantiza que el staff
                // se entere del envío aunque el destino sea prospecto o ticket (best-effort).
                $inbox->notify(
                    "Nuevo formulario: {$formName}",
                    array_values(array_filter([
                        $name !== '' ? "Nombre: {$name}" : null,
                        $email !== '' ? "Correo: {$email}" : null,
                        $phone !== null ? "Teléfono: {$phone}" : null,
                        $company !== null ? "Empresa: {$company}" : null,
                        $message !== '' ? "Mensaje: {$message}" : null,
                        ! empty($submission->page_url) ? "Página: {$submission->page_url}" : null,
                    ])),
                    $email !== '' ? $email : null,
                    $form->brand_id,
                    $this->organizationId,
                );

                DB::table('web_form_submissions')->where('id', $this->submissionId)->update([
                    'status' => 'routed',
                    'lead_id' => $leadId,
                    'ticket_id' => $ticketId,
                    'emailed_at' => $emailedAt,
                    'routed_at' => now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ]);

                $audit->record(
                    'web_form_submission.routed',
                    'web_form_submission',
                    $this->submissionId,
                    null,
                    ['destination' => $form->destination, 'lead_id' => $leadId, 'ticket_id' => $ticketId],
                );
            });
        } catch (Throwable $e) {
            $this->markFailed($e->getMessage());

            throw $e; // deja que la cola reintente con backoff()
        }
    }

    public function failed(Throwable $e): void
    {
        $this->markFailed($e->getMessage());
    }

    /**
     * @return array<string, mixed>|string  fillable de Lead más attribution/marketing_consent
     */
    private function createLead(LeadService $leads, object $form, object $submission, string $name, string $email, ?string $phone, ?string $company): string
    {
        $leads->ensureDefaults();
        $lead = $leads->create([
            'name' => $name !== '' ? $name : ($email !== '' ? $email : 'Prospecto web'),
            'email' => $email !== '' ? $email : null,
            'phone' => $phone,
            'company_name' => $company,
            'brand_id' => $form->brand_id,
            'lead_channel_id' => $form->lead_channel_id,
            'owner_id' => $form->owner_user_id,
            'attribution' => json_decode((string) ($submission->attribution ?? '{}'), true) ?: [],
            'marketing_consent' => (bool) $submission->consent_given && $form->consent_purpose === 'marketing',
        ], 'automation'); // automatizado: el job no tiene usuario (source 'form' exigiría changed_by)

        return (string) $lead->id;
    }

    private function createTicket(SlaService $sla, TicketAssignment $assignment, TicketAutoReply $autoReply, AuditLogger $audit, object $form, string $name, string $email, ?string $phone, ?string $company, string $message, string $formName): string
    {
        $org = $this->organizationId;
        DB::table('code_sequences')->insertOrIgnore([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'organization_id' => $org, 'entity' => 'ticket', 'prefix' => 'TCK', 'padding' => 6, 'next_value' => 1,
        ]);
        $number = DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'ticket'])->code;

        $type = (string) ($form->ticket_type ?: 'request');
        // Departamento explícito del formulario, o enrutado por tipo (RN-HLP-013) antes de crear.
        $dept = ! empty($form->ticket_department)
            ? (string) $form->ticket_department
            : $assignment->resolveDepartment($type, $form->brand_id);

        $ticket = Ticket::query()->create([
            'number' => $number,
            'brand_id' => $form->brand_id,
            'type' => $type,
            'channel' => 'web_form',
            'subject' => $formName,
            'department' => $dept,
            'custom' => array_filter([
                'web_form_name' => $name !== '' ? $name : null,
                'web_form_email' => $email !== '' ? $email : null,
                'web_form_phone' => $phone,
                'web_form_company' => $company,
            ], fn ($v) => $v !== null),
        ]);
        $sla->applyOnCreate($ticket);
        $assignment->autoAssign($ticket);

        TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'author_type' => 'system',
            'channel' => 'portal', // origen web; ticket_messages.channel no admite 'web_form'
            'body' => $this->ticketBody($name, $email, $phone, $company, $message),
            'is_internal' => false,
        ]);

        $audit->record('ticket.created', 'ticket', (string) $ticket->id, null, ['channel' => 'web_form', 'web_form' => true]);
        $autoReply->sendFor($ticket);

        return (string) $ticket->id;
    }

    private function sendEmail(object $form, string $formName, string $name, string $email, ?string $phone, ?string $company, string $message, string $pageUrl): void
    {
        // Destino explícito del formulario (lo fija el inquilino). Si no hay, NO se cae al
        // buzón global de la operadora: el aviso interno por marca ya se mandó arriba
        // (CompanyInboxNotifier), así no se filtran datos de clientes entre organizaciones.
        $to = trim((string) ($form->notify_email ?? ''));
        if ($to === '') {
            return; // sin destino propio: best-effort, no rompe (ya hubo aviso por marca)
        }

        $body = implode("\n", array_values(array_filter([
            $name !== '' ? "Nombre: {$name}" : null,
            $email !== '' ? "Correo: {$email}" : null,
            $phone !== null ? "Teléfono: {$phone}" : null,
            $company !== null ? "Empresa: {$company}" : null,
            $message !== '' ? "Mensaje: {$message}" : null,
            $pageUrl !== '' ? "Página: {$pageUrl}" : null,
        ])));

        Mail::to($to)->queue(new CompanyInboxMail("Nuevo formulario: {$formName}", $body, $email !== '' ? $email : null));
    }

    private function ticketBody(string $name, string $email, ?string $phone, ?string $company, string $message): string
    {
        return implode("\n", array_values(array_filter([
            $name !== '' ? "Nombre: {$name}" : null,
            $email !== '' ? "Correo: {$email}" : null,
            $phone !== null ? "Teléfono: {$phone}" : null,
            $company !== null ? "Empresa: {$company}" : null,
            '',
            $message !== '' ? $message : '(sin mensaje)',
        ], fn ($v) => $v !== null)));
    }

    private function markFailed(string $error): void
    {
        DB::table('web_form_submissions')->where('id', $this->submissionId)
            ->whereIn('status', ['received', 'failed'])
            ->update(['status' => 'failed', 'last_error' => mb_substr($error, 0, 500), 'updated_at' => now()]);
    }

    private function pickLocale(mixed $json): string
    {
        $decoded = is_string($json) ? (json_decode($json, true) ?: []) : (is_array($json) ? $json : []);
        if (! is_array($decoded) || $decoded === []) {
            return '';
        }

        return (string) ($decoded['es'] ?? (reset($decoded) ?: ''));
    }
}
