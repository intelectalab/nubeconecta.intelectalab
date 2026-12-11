<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo de verificación del registro de un inquilino (M-TEN, F1). Lleva el
 * enlace a la página de la web comercial (`tenancy.signup.verify_url`) con el
 * token firmado. Sin contraseñas ni datos sensibles.
 */
final class TenantSignupVerificationMail extends Mailable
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
