<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Notifications\Services\UserNotifier;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Aviso inmediato de ticket crítico (RN-HLP-015, historia 519).
 *
 * Con `helpdesk.critical_alert.enabled` activo para la marca, al crearse un ticket
 * `critical` o al subir a `critical` se avisa al responsable, a las personas del
 * departamento (`users.helpdesk_departments`) y a
 * `helpdesk.critical_alert.extra_recipients` (roles o usuarios), por los canales de
 * `helpdesk.critical_alert.channels` (correo y panel), con número, asunto, cliente,
 * vencimiento de la primera respuesta y enlace al ticket.
 *
 * Un aviso por cada paso a crítico y nunca duplicado: cada transición incrementa
 * `custom.critical_alert_seq` (markTransition) y el envío guarda
 * `custom.critical_alert_notified_seq`; un reintento con la misma secuencia no hace nada.
 * El contador se persiste sin subir `version` (no es una edición del usuario).
 */
final class TicketCriticalAlert
{
    public function __construct(
        private readonly SettingsResolver $settings,
        private readonly UserNotifier $userNotifier,
        private readonly NotificationService $notifications,
    ) {}

    /** Marca una nueva transición a crítico (llamar dentro de la transacción de la acción). */
    public function markTransition(Ticket $ticket): void
    {
        $custom = (array) $ticket->custom;
        $custom['critical_alert_seq'] = (int) ($custom['critical_alert_seq'] ?? 0) + 1;
        $ticket->custom = $custom;
        DB::table('tickets')->where('id', $ticket->id)->update([
            'custom' => json_encode($custom, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    /** Envía el aviso de la transición pendiente (llamar DESPUÉS de confirmar la transacción). */
    public function alert(Ticket $ticket): void
    {
        if ($ticket->priority !== 'critical') {
            return;
        }
        $context = $ticket->brand_id !== null ? ['brand' => $ticket->brand_id] : [];
        if (! (bool) $this->settings->get('helpdesk.critical_alert.enabled', $context)) {
            return;
        }

        $custom = (array) $ticket->custom;
        $seq = (int) ($custom['critical_alert_seq'] ?? 0);
        $notified = (int) ($custom['critical_alert_notified_seq'] ?? 0);
        if ($seq < 1 || $notified >= $seq) {
            return; // sin transición pendiente o ya avisada: idempotente
        }

        $recipients = $this->recipients($ticket, $context);
        if ($recipients !== []) {
            $channels = $this->settings->get('helpdesk.critical_alert.channels');
            $channels = is_array($channels) ? $channels : ['email', 'portal'];
            $variables = $this->variables($ticket);
            $link = '#tickets/'.$ticket->number;

            if (in_array('portal', $channels, true)) {
                foreach ($recipients as $userId) {
                    $this->userNotifier->toUser($ticket->organization_id, $userId, 'ticket.critical', 'Ticket crítico', $ticket->number.' · '.$ticket->subject, $link);
                }
            }
            if (in_array('email', $channels, true)) {
                $this->emailRecipients($ticket, $recipients, $seq, $variables);
            }
        }

        // Marca la secuencia como avisada (sin subir version).
        $custom['critical_alert_notified_seq'] = $seq;
        $ticket->custom = $custom;
        DB::table('tickets')->where('id', $ticket->id)->update([
            'custom' => json_encode($custom, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string,string|null>  $context
     * @return list<string> ids de usuario, sin duplicados ni el actor
     */
    private function recipients(Ticket $ticket, array $context): array
    {
        $org = $ticket->organization_id;
        $ids = [];
        if ($ticket->assignee_id !== null) {
            $ids[] = (string) $ticket->assignee_id;
        }

        if (is_string($ticket->department) && $ticket->department !== '') {
            $ids = array_merge($ids, DB::table('users')
                ->where('organization_id', $org)->where('type', 'staff')->where('status', 'active')->whereNull('deleted_at')
                ->whereRaw('helpdesk_departments @> ?', [json_encode([$ticket->department], JSON_THROW_ON_ERROR)])
                ->pluck('id')->map(fn ($id): string => (string) $id)->all());
        }

        $extra = $this->settings->get('helpdesk.critical_alert.extra_recipients', $context);
        $extra = array_values(array_filter(is_array($extra) ? $extra : [], 'is_string'));
        $userTokens = array_values(array_filter($extra, fn (string $t): bool => Str::isUuid($t)));
        $roleCodes = array_values(array_filter($extra, fn (string $t): bool => ! Str::isUuid($t)));
        $ids = array_merge($ids, $userTokens);
        if ($roleCodes !== []) {
            $ids = array_merge($ids, DB::table('users as u')
                ->join('user_roles as ur', 'ur.user_id', '=', 'u.id')
                ->join('roles as r', 'r.id', '=', 'ur.role_id')
                ->where('u.organization_id', $org)->where('r.organization_id', $org)
                ->where('u.type', 'staff')->where('u.status', 'active')->whereNull('u.deleted_at')
                ->whereIn('r.code', $roleCodes)
                ->where(fn ($q) => $q->whereNull('ur.expires_at')->orWhere('ur.expires_at', '>', now()))
                ->distinct()->pluck('u.id')->map(fn ($id): string => (string) $id)->all());
        }

        $actor = auth()->id() !== null ? (string) auth()->id() : null;

        return array_values(array_unique(array_filter($ids, fn (string $id): bool => $id !== $actor)));
    }

    /**
     * @param  list<string>  $recipients
     * @param  array<string,string>  $variables
     */
    private function emailRecipients(Ticket $ticket, array $recipients, int $seq, array $variables): void
    {
        $emails = DB::table('users')->whereIn('id', $recipients)->whereNotNull('email')->pluck('email', 'id');
        foreach ($recipients as $userId) {
            $email = $emails[$userId] ?? null;
            if (! is_string($email) || $email === '') {
                continue;
            }
            try {
                $this->notifications->send([
                    'event' => 'ticket.critical',
                    'template_code' => 'ticket.critical',
                    'recipient_address' => $email,
                    'recipient_user_id' => $userId,
                    'customer_id' => $ticket->customer_id,
                    'brand_id' => $ticket->brand_id,
                    'entity_type' => 'ticket',
                    'entity_id' => $ticket->id,
                    'dedupe_key' => 'ticket.critical:'.$ticket->id.':'.$seq.':'.$userId,
                    'locale' => 'es',
                    'variables' => $variables,
                ]);
            } catch (Throwable) {
                // Mejor esfuerzo: un fallo de correo no debe tumbar la acción del ticket.
            }
        }
    }

    /** @return array<string,string> */
    private function variables(Ticket $ticket): array
    {
        $cliente = '(sin cliente)';
        if ($ticket->customer_id !== null) {
            $row = DB::table('customers')->where('id', $ticket->customer_id)->first(['trade_name', 'legal_name']);
            if ($row !== null) {
                $cliente = (string) ($row->trade_name ?: $row->legal_name);
            }
        }

        $vence = $ticket->first_response_due_at !== null
            ? CarbonImmutable::instance($ticket->first_response_due_at)->setTimezone('America/Lima')->format('d/m/Y H:i')
            : 'por confirmar';

        return [
            'numero' => (string) $ticket->number,
            'asunto' => (string) $ticket->subject,
            'cliente' => $cliente,
            'prioritario' => '', // soporte prioritario de proveedor: pendiente de TEN (historia 517)
            'vence' => $vence,
            'enlace' => rtrim((string) config('app.url'), '/').'/admin/#tickets/'.$ticket->number,
        ];
    }
}
