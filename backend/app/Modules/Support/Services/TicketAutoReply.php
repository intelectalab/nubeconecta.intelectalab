<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Customers\Models\Contact;
use App\Modules\Notifications\Models\NotificationTemplate;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Settings\Services\BusinessCalendar;
use App\Modules\Settings\Services\SettingsResolver;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Respuesta automática al recibir un ticket (RN-HLP-011/012, historia 518).
 *
 * Con `helpdesk.auto_reply.enabled` activo para la marca del ticket y su canal
 * en `helpdesk.auto_reply.channels`, agrega un mensaje PÚBLICO del sistema con la
 * plantilla `ticket.received` (número, asunto, prioridad, objetivo de primera
 * respuesta y aviso de fuera de horario si corresponde) y, por correo, lo envía.
 *
 * - No cuenta como primera respuesta: no toca `first_responded_at`; el SLA sigue.
 * - Una sola vez por ticket (marca de idempotencia en `external_message_id`).
 * - Nunca a tickets creados por el personal (el panel no la invoca), por
 *   monitoreo (canal fuera de la lista) ni a correos con `Auto-Submitted` != no
 *   (el llamador pasa `$autoSubmitted = true`).
 * - Por WhatsApp solo queda el registro interno: sin conector aprobado no se
 *   envía nada por fuera (se deja el mensaje del sistema en el hilo).
 *
 * Todo texto de aviso vive en la plantilla; aquí solo se arman los datos.
 */
final class TicketAutoReply
{
    public function __construct(
        private readonly SettingsResolver $settings,
        private readonly BusinessCalendar $calendar,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function sendFor(Ticket $ticket, bool $autoSubmitted = false): void
    {
        if ($autoSubmitted) {
            return;
        }

        $context = $ticket->brand_id !== null ? ['brand' => $ticket->brand_id] : [];
        if (! (bool) $this->settings->get('helpdesk.auto_reply.enabled', $context)) {
            return;
        }
        $channels = $this->settings->get('helpdesk.auto_reply.channels', $context);
        $channels = is_array($channels) ? $channels : [];
        if (! in_array($ticket->channel, $channels, true)) {
            return;
        }

        // Idempotencia: una sola respuesta automática por ticket.
        $marker = 'auto-reply:'.$ticket->id;
        if (TicketMessage::query()->where('ticket_id', $ticket->id)->where('external_message_id', $marker)->exists()) {
            return;
        }

        $template = $this->template($ticket->brand_id);
        if ($template === null) {
            return; // Sin plantilla no hay texto que enviar (no se inventa copy en código).
        }

        $variables = $this->variables($ticket);
        $body = $this->renderText($template->body, $variables);

        try {
            TicketMessage::query()->create([
                'ticket_id' => $ticket->id,
                'author_type' => 'system',
                'channel' => $this->messageChannel($ticket->channel),
                'body' => $body,
                'is_internal' => false,
                'external_message_id' => $marker,
            ]);
        } catch (QueryException $exception) {
            // 23505: carrera con otra inserción (mismo marcador) — ya respondido.
            if (($exception->errorInfo[0] ?? null) === '23505') {
                return;
            }
            throw $exception;
        }

        // Entrega externa solo por correo; el portal entrega en el hilo del ticket.
        if ($ticket->channel === 'email') {
            $this->sendEmail($ticket, $variables);
        }

        $this->audit->record('ticket.auto_reply.sent', 'ticket', $ticket->id, null, ['channel' => $ticket->channel]);
    }

    /** @return array<string,string> */
    private function variables(Ticket $ticket): array
    {
        $prioridad = match ($ticket->priority) {
            'critical' => 'crítica',
            'high' => 'alta',
            'medium' => 'media',
            'low' => 'baja',
            default => (string) $ticket->priority,
        };

        $primeraRespuesta = '';
        if ($ticket->first_response_due_at !== null) {
            $primeraRespuesta = ', antes del '.CarbonImmutable::instance($ticket->first_response_due_at)->setTimezone('America/Lima')->format('d/m/Y H:i');
        }

        return [
            'numero' => (string) $ticket->number,
            'asunto' => (string) $ticket->subject,
            'prioridad' => $prioridad,
            'primera_respuesta' => $primeraRespuesta,
            'atencion_desde' => $this->outOfHoursSuffix($ticket),
        ];
    }

    /** Sufijo con el próximo día hábil cuando el ticket entró fuera de horario; '' si está dentro o no hay calendario. */
    private function outOfHoursSuffix(Ticket $ticket): string
    {
        $instant = CarbonImmutable::instance($ticket->created_at ?? CarbonImmutable::now());
        try {
            if ($this->calendar->isOpenAt($instant)) {
                return '';
            }

            return ', a partir del '.$this->calendar->nextBusinessDay($instant)->format('d/m/Y');
        } catch (Throwable) {
            return ''; // Sin horario configurado: sin aviso de fuera de horario.
        }
    }

    private function template(?string $brandId): ?NotificationTemplate
    {
        return NotificationTemplate::query()
            ->where('code', 'ticket.received')
            ->where('channel', 'email')
            ->where('is_active', true)
            ->where('locale', 'es')
            ->where(function ($query) use ($brandId): void {
                if ($brandId !== null) {
                    $query->where('brand_id', $brandId)->orWhereNull('brand_id');
                } else {
                    $query->whereNull('brand_id');
                }
            })
            ->orderByRaw('brand_id is null') // la de la marca gana sobre la global
            ->first();
    }

    /** @param array<string,string> $variables */
    private function sendEmail(Ticket $ticket, array $variables): void
    {
        $email = Contact::query()->whereKey($ticket->contact_id)->value('email')
            ?? (is_array($ticket->custom) ? ($ticket->custom['inbound_from'] ?? null) : null);
        if (! is_string($email) || $email === '') {
            return;
        }

        try {
            $this->notifications->send([
                'event' => 'ticket.received',
                'template_code' => 'ticket.received',
                'recipient_address' => $email,
                'customer_id' => $ticket->customer_id,
                'recipient_contact_id' => $ticket->contact_id,
                'brand_id' => $ticket->brand_id,
                'entity_type' => 'ticket',
                'entity_id' => $ticket->id,
                'dedupe_key' => 'ticket.received:'.$ticket->id,
                'locale' => 'es',
                'variables' => $variables,
            ]);
        } catch (Throwable) {
            // Mejor esfuerzo: un fallo de correo no debe tumbar la creación del ticket.
        }
    }

    /** Mapea el canal del ticket a uno válido para ticket_messages.channel. */
    private function messageChannel(string $ticketChannel): string
    {
        return match ($ticketChannel) {
            'email' => 'email',
            'whatsapp' => 'whatsapp',
            'phone' => 'phone',
            'internal' => 'internal',
            default => 'portal', // portal, web_form, assistant, monitoring, …
        };
    }

    /** @param array<string,string> $variables */
    private function renderText(string $html, array $variables): string
    {
        $filled = preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', static fn (array $m): string => (string) ($variables[$m[1]] ?? ''), $html) ?? $html;
        $withBreaks = preg_replace('/<\/p>|<br\s*\/?>/i', "\n", $filled) ?? $filled;
        $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
