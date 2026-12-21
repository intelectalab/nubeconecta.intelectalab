<?php

declare(strict_types=1);

namespace App\Modules\Support\Services;

use App\Modules\Customers\Models\Contact;
use App\Modules\Support\Models\Ticket;
use App\Modules\Support\Models\TicketMessage;
use App\Shared\Audit\AuditLogger;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Convierte un correo entrante (webhook de Elastic Email) en un ticket o en una
 * respuesta del cliente a un ticket existente.
 *
 * - Deduplica por el Message-ID del correo (tabla webhook_events, única por
 *   organización+proveedor+id externo); un reenvío del mismo correo se ignora.
 * - Si el asunto trae un código de ticket (p. ej. «TCK-000123»), la respuesta se
 *   adjunta a ese ticket (y lo reabre si estaba resuelto/cerrado).
 * - Si no, crea un ticket nuevo por correo. El remitente se empareja con un
 *   contacto existente por su correo; si no hay, el ticket queda sin cliente y el
 *   remitente se guarda en `custom` para que el agente lo asigne.
 *
 * El cuerpo se guarda como TEXTO (nunca HTML en crudo). Los adjuntos no se
 * almacenan todavía (pendiente de S3/Files): solo se anota su nombre en el cuerpo.
 */
final class InboundMailProcessor
{
    public function __construct(
        private readonly CurrentOrganization $organization,
        private readonly SlaService $sla,
        private readonly AuditLogger $audit,
        private readonly TicketAutoReply $autoReply,
        private readonly TicketAssignment $assignment,
    ) {}

    /**
     * @param  array<string,mixed>  $payload  campos del webhook (from_email, subject, body_text, header_list, attN_name…)
     * @return array{status:string, ticket_id?:string, number?:string}
     */
    public function process(array $payload): array
    {
        $org = $this->organization->id();

        $fromEmail = $this->cleanEmail((string) ($payload['from_email'] ?? $payload['env_from'] ?? ''));
        $fromName = $this->clip(trim((string) ($payload['from_name'] ?? '')), 255);
        $subject = $this->clip(trim((string) ($payload['subject'] ?? '')), 500);
        $subject = $subject !== '' ? $subject : '(sin asunto)';

        $headers = $this->parseHeaders((string) ($payload['header_list'] ?? ''));
        $messageId = $this->clip($headers['message-id'] ?? '', 200);
        $inReplyTo = $this->clip($headers['in-reply-to'] ?? '', 500);
        $inReplyTo = $inReplyTo !== '' ? $inReplyTo : null;

        // RFC 3834: un correo con Auto-Submitted distinto de «no» es automático; no se le responde.
        $autoSubmitted = $this->isAutoSubmitted($headers);

        $body = $this->bodyText($payload);

        // Id externo para idempotencia: el Message-ID, o un hash estable del contenido.
        $externalId = $messageId !== ''
            ? $messageId
            : 'sha:'.hash('sha256', $fromEmail.'|'.$subject.'|'.$body);

        // Puerta de idempotencia + registro del evento crudo (sin el binario de adjuntos).
        $inserted = DB::table('webhook_events')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'organization_id' => $org,
            'provider' => 'elastic_email',
            'external_event_id' => $externalId,
            'event_type' => 'inbound',
            'signature_valid' => true,
            'payload' => json_encode($this->redactPayload($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'headers' => json_encode(['from' => $fromEmail, 'message-id' => $messageId], JSON_THROW_ON_ERROR),
        ]);
        if ($inserted === 0) {
            return ['status' => 'duplicate'];
        }

        if ($fromEmail === '' || $body === '') {
            return ['status' => 'ignored'];
        }

        $attachments = $this->attachmentNames($payload);
        if ($attachments !== []) {
            $body .= "\n\n— Adjuntos recibidos (no almacenados aún): ".implode(', ', $attachments);
        }

        $contact = Contact::query()
            ->where('organization_id', $org)
            ->whereNull('deleted_at')
            ->whereRaw('lower(email) = ?', [mb_strtolower($fromEmail)])
            ->first();

        return DB::transaction(function () use ($org, $subject, $body, $externalId, $inReplyTo, $contact, $fromEmail, $fromName, $autoSubmitted): array {
            $matched = $this->matchTicket($org, $subject);

            // Solo se adjunta como mensaje del cliente a un ticket existente si el remitente
            // pertenece a ese ticket (A1): su propio contacto, un contacto del mismo cliente, o
            // el mismo remitente externo que lo abrió por correo. Un correo con un número de
            // ticket (correlativo adivinable) y un From ajeno NO se inyecta en el ticket de otro
            // cliente ni lo reabre: se abre un ticket nuevo —sin vincular— para que un agente lo
            // revise, y el intento queda en auditoría.
            if ($matched !== null && $this->senderBelongsToTicket($matched, $contact, $fromEmail)) {
                $this->appendMessage($matched, $body, $externalId, $inReplyTo, $contact, false);

                return ['status' => 'appended', 'ticket_id' => $matched->id, 'number' => $matched->number];
            }
            if ($matched !== null) {
                $this->audit->record('ticket.inbound.sender_mismatch', 'ticket', $matched->id, null,
                    ['from' => $fromEmail, 'subject' => $subject, 'inbound' => true]);
            }

            $ticket = $this->createTicket($org, $subject, $contact, $fromEmail, $fromName, $matched?->number);
            $this->appendMessage($ticket, $body, $externalId, $inReplyTo, $contact, true);
            $this->audit->record('ticket.created', 'ticket', $ticket->id, null, ['channel' => 'email', 'inbound' => true, 'from' => $fromEmail]);
            // Respuesta automática de recepción (RN-HLP-011); se omite si el correo venía autogenerado.
            $this->autoReply->sendFor($ticket, $autoSubmitted);

            return ['status' => 'created', 'ticket_id' => $ticket->id, 'number' => $ticket->number];
        });
    }

    /** Busca un ticket cuyo número aparezca en el asunto (p. ej. «Re: … TCK-000123»). */
    private function matchTicket(string $org, string $subject): ?Ticket
    {
        if (preg_match_all('/\b([A-Z]{2,5}-\d{3,})\b/', mb_strtoupper($subject), $m) === 0) {
            return null;
        }
        $codes = array_values(array_unique($m[1]));

        return Ticket::query()
            ->where('organization_id', $org)
            ->whereNull('deleted_at')
            ->whereIn('number', $codes)
            ->first();
    }

    /**
     * ¿El remitente del correo pertenece a este ticket? Prueba de identidad para
     * adjuntar un correo entrante como mensaje del cliente (A1). El contacto, si no es
     * nulo, se emparejó por correo dentro de la organización, así que su identidad ya
     * está probada por el propio correo.
     */
    private function senderBelongsToTicket(Ticket $ticket, ?Contact $contact, string $fromEmail): bool
    {
        // El remitente es el contacto exacto del ticket.
        if ($contact !== null && $ticket->contact_id !== null && $contact->id === $ticket->contact_id) {
            return true;
        }
        // El remitente es un contacto del mismo cliente del ticket.
        if ($contact !== null && $ticket->customer_id !== null && $contact->customer_id === $ticket->customer_id) {
            return true;
        }
        // Ticket abierto por correo (sin cliente ni contacto): continúa el mismo remitente externo.
        if ($ticket->customer_id === null && $ticket->contact_id === null) {
            $inboundFrom = mb_strtolower(trim((string) ($ticket->custom['inbound_from'] ?? '')));

            return $inboundFrom !== '' && $inboundFrom === mb_strtolower($fromEmail);
        }

        return false;
    }

    private function appendMessage(Ticket $ticket, string $body, string $externalId, ?string $inReplyTo, ?Contact $contact, bool $isFirst): void
    {
        TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'author_type' => 'customer',
            'author_contact_id' => $contact?->id,
            'channel' => 'email',
            'body' => $body,
            'is_internal' => false,
            'external_message_id' => $externalId,
            'in_reply_to' => $inReplyTo,
        ]);

        $updates = ['last_customer_activity_at' => now()];
        if (in_array($ticket->status, ['resolved', 'closed'], true)) {
            $updates['status'] = 'reopened';
            $updates['reopened_count'] = $ticket->reopened_count + 1;
        } elseif (! $isFirst && in_array($ticket->status, ['new', 'waiting_customer'], true)) {
            $updates['status'] = 'open';
        }
        $ticket->forceFill($updates)->save();

        $this->audit->record('ticket.message.created', 'ticket', $ticket->id, null, ['channel' => 'email', 'inbound' => true]);
    }

    private function createTicket(string $org, string $subject, ?Contact $contact, string $fromEmail, string $fromName, ?string $referencedNumber = null): Ticket
    {
        DB::table('code_sequences')->insertOrIgnore([
            'organization_id' => $org, 'entity' => 'ticket', 'prefix' => 'TCK', 'padding' => 6, 'next_value' => 1,
        ]);
        $number = DB::selectOne('select hub_next_code(?, ?) as code', [$org, 'ticket'])->code;

        // Enruta al departamento por tipo antes de crear (RN-HLP-013): sin un segundo save que suba la versión.
        $dept = $this->assignment->resolveDepartment('request', null);

        $custom = $contact === null ? ['inbound_from' => $fromEmail, 'inbound_from_name' => $fromName] : [];
        // El correo citaba el número de otro ticket al que el remitente no pertenece: se anota
        // para que el agente pueda vincularlo si fuera legítimo (nunca se inyecta en aquel).
        if ($referencedNumber !== null) {
            $custom['inbound_referenced_ticket'] = $referencedNumber;
        }

        $ticket = Ticket::query()->create([
            'number' => $number,
            'customer_id' => $contact?->customer_id,
            'contact_id' => $contact?->id,
            'type' => 'request',
            'channel' => 'email',
            'subject' => $subject,
            'department' => $dept,
            'custom' => $custom,
        ]);
        // Asigna automáticamente al departamento (RN-HLP-014).
        $this->sla->applyOnCreate($ticket);
        $this->assignment->autoAssign($ticket);

        return $ticket;
    }

    /** Cuerpo del correo como texto; prefiere body_text y degrada el HTML a texto. */
    private function bodyText(array $payload): string
    {
        $text = trim((string) ($payload['body_text'] ?? ''));
        if ($text !== '') {
            return $this->clip($text, 50000);
        }
        $html = (string) ($payload['body_html'] ?? '');
        if ($html === '') {
            return '';
        }
        $withBreaks = preg_replace('/<(br|\/p|\/div|\/li|\/tr)[^>]*>/i', "\n", $html) ?? $html;
        $plain = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace("/[ \t]+/", ' ', $plain) ?? $plain;
        $plain = preg_replace("/\n{3,}/", "\n\n", $plain) ?? $plain;

        return $this->clip(trim($plain), 50000);
    }

    /** ¿El correo es autogenerado (Auto-Submitted distinto de «no»)? Entonces no se le responde. */
    private function isAutoSubmitted(array $headers): bool
    {
        $value = strtolower(trim($headers['auto-submitted'] ?? 'no'));

        return $value !== '' && $value !== 'no';
    }

    /** @return array<string,string> cabeceras con nombre en minúscula (primera ocurrencia) */
    private function parseHeaders(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\n/', $raw) ?: [] as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $pos)));
            if ($name === '' || isset($out[$name])) {
                continue;
            }
            $out[$name] = trim(substr($line, $pos + 1));
        }

        return $out;
    }

    /** @return list<string> nombres de los adjuntos (att1_name, att2_name, …) */
    private function attachmentNames(array $payload): array
    {
        $names = [];
        $i = 1;
        while (array_key_exists("att{$i}_name", $payload)) {
            $n = trim((string) $payload["att{$i}_name"]);
            if ($n !== '') {
                $names[] = $this->clip($n, 200);
            }
            $i++;
        }

        return $names;
    }

    /** Copia del payload para auditoría sin el binario de adjuntos ni el token. */
    private function redactPayload(array $payload): array
    {
        $out = [];
        foreach ($payload as $k => $v) {
            $key = (string) $k;
            if (preg_match('/_content$/i', $key) === 1) {
                $out[$key] = '[omitido]';

                continue;
            }
            if (in_array(strtolower($key), ['token', 'secret'], true)) {
                continue;
            }
            $out[$key] = is_scalar($v) ? $this->clip((string) $v, 20000) : $v;
        }

        return $out;
    }

    private function cleanEmail(string $raw): string
    {
        if (preg_match('/<([^>]+)>/', $raw, $m) === 1) {
            $raw = $m[1];
        }
        $raw = trim($raw);

        return filter_var($raw, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($raw) : '';
    }

    private function clip(string $value, int $max): string
    {
        return mb_substr($value, 0, $max);
    }
}
