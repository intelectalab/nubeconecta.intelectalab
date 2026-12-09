<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Código de verificación en dos pasos enviado por correo (alternativa a la app
 * de autenticación). El código es de un solo uso y caduca; nunca se registra.
 */
final class MfaCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $code,
        public readonly int $minutes,
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $brand = (string) config('hub.portal.brand');

        return new Envelope(subject: "Tu código de verificación de {$brand}: {$this->code}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.mfa-code',
            text: 'mail.mfa-code-text',
            with: ['brand' => (string) config('hub.portal.brand')],
        );
    }
}
