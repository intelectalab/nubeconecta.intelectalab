<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

use App\Modules\Notifications\Services\TenantMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso interno a la bandeja de la empresa (config hub.support.company_inbox) cuando
 * entra algo de un cliente: una queja o un ticket. NO va al cliente. El reply-to se
 * fija al correo del cliente para que el equipo responda directo desde su bandeja.
 *
 * Se envía en TEXTO PLANO a propósito: un aviso operativo sobrio evita que Gmail lo
 * clasifique como "Promociones" y lo deja en la bandeja Principal.
 */
final class CompanyInboxMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $body,
        public readonly ?string $replyToAddress = null,
        public readonly ?string $fromAddress = null,
        public readonly ?string $fromName = null,
        public readonly ?string $organizationId = null,
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function send($mailer)
    {
        // Transporte POR INQUILINO (D-46): si la organización tiene su propio SMTP
        // (cuenta elastic_email en su Bóveda) el aviso sale por ahí; si no, por el mailer
        // por defecto (operadora). Se resuelve aquí para que sobreviva a la cola.
        if ($this->organizationId !== null) {
            $tenantMailer = app(TenantMailer::class)->forOrganization($this->organizationId);
            if ($tenantMailer !== null) {
                $mailer = $tenantMailer;
            }
        }

        return parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        $replyTo = $this->replyToAddress !== null && filter_var($this->replyToAddress, FILTER_VALIDATE_EMAIL)
            ? [new Address($this->replyToAddress)]
            : [];

        // Remitente de la marca del inquilino (D-46), si se resolvió uno válido; si no,
        // el remitente por defecto del sistema (lo fija el transporte del mailer).
        $from = $this->fromAddress !== null && filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL)
            ? new Address($this->fromAddress, $this->fromName !== null && $this->fromName !== '' ? $this->fromName : null)
            : null;

        return new Envelope(subject: $this->subjectLine, from: $from, replyTo: $replyTo);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.company-inbox-plain', with: ['body' => $this->body]);
    }
}
