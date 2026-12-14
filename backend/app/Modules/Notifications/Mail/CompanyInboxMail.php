<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Mail;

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
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $replyTo = $this->replyToAddress !== null && filter_var($this->replyToAddress, FILTER_VALIDATE_EMAIL)
            ? [new Address($this->replyToAddress)]
            : [];

        return new Envelope(subject: $this->subjectLine, replyTo: $replyTo);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.company-inbox-plain', with: ['body' => $this->body]);
    }
}
