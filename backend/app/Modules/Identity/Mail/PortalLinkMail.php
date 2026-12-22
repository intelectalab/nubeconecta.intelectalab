<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo con enlace de un solo uso al portal: invitación (#/activar) o
 * restablecimiento de contraseña (#/restablecer). Sin contraseñas ni datos sensibles.
 */
final class PortalLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $kind,        // invitation | password_reset
        public readonly string $recipientName,
        public readonly string $url,
        public readonly string $expiresIn,   // "72 horas", "60 minutos"
        public readonly string $audience = 'portal', // portal (cliente) | panel (staff)
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    /**
     * $audience: 'portal' → portal del cliente; 'panel' → panel administrativo (staff).
     * $baseOverride: URL base del portal del inquilino (dominio propio W6). Solo aplica
     * al portal del cliente; el panel siempre usa la URL comercial del operador.
     */
    public static function link(string $kind, string $token, string $audience = 'portal', ?string $baseOverride = null): string
    {
        $route = $kind === 'invitation' ? 'activar' : 'restablecer';
        $base = $audience === 'panel'
            ? (string) config('hub.commercial.panel_url')
            : ($baseOverride !== null && $baseOverride !== '' ? $baseOverride : (string) config('hub.portal.url'));

        return rtrim($base, '/').'/#/'.$route.'?token='.urlencode($token);
    }

    public function envelope(): Envelope
    {
        $brand = (string) config('hub.portal.brand');
        $place = $this->audience === 'panel' ? 'el panel' : 'el portal';

        return new Envelope(subject: $this->kind === 'invitation'
            ? "Activa tu cuenta en {$place} de {$brand}"
            : "Restablece tu contraseña — {$brand}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.portal-link', text: 'mail.portal-link-text', with: [
            'brand' => (string) config('hub.portal.brand'),
            'audience' => $this->audience,
        ]);
    }
}
