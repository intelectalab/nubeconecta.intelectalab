<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo de verificación del registro de un inquilino (M-TEN, F1). Lleva el
 * enlace a la página de la web comercial (`tenancy.signup.verify_url`) con el
 * token firmado. Sin contraseñas ni datos sensibles.
 *
 * Se ENCOLA (ShouldQueue, cola `notifications`, afterCommit): el alta no debe
 * fallar con 500 si el SMTP tarda o está caído; el envío se reintenta en segundo
 * plano. El worker procesa la cola redis.
 */
final class TenantSignupVerificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $companyName,
        public readonly string $url,
        public readonly string $expiresIn,   // p. ej. "24 horas"
        public readonly string $brand,
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Verifica tu correo para crear tu cuenta en {$this->brand}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'tenancy::mail.signup-verification',
            text: 'tenancy::mail.signup-verification-text',
        );
    }
}
